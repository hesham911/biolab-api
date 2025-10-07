<?php

namespace App\Services\V1;

use App\Models\Ticket;
use App\Models\TicketVisit;
use misterspelik\LaravelPdf\Facades\Pdf;
use Illuminate\Support\Facades\Storage;

class PdfReportService
{
    public function generateTicketReport(Ticket $ticket, TicketVisit $visit): string
    {
        $data = [
            'ticket' => $ticket->load([
                'customer.employee.user',
                'productSerial.product',
                'assignedEngineer.employee.user',
                'assignedBranch',
                'clientRequestDetails'
            ]),
            'visit' => $visit->load([
                'reportForm',
                'signatures'
            ]),
            'reportForm' => $visit->reportForm,
            'signatures' => [
                'engineer' => $visit->getEngineerSignature(),
                'instrument_user' => $visit->getInstrumentUserSignature(),
            ],
        ];

        $pdf = Pdf::loadView('reports.ticket-report', $data);
        
        $filename = "ticket_{$ticket->id}_visit_{$visit->id}_" . now()->format('Y-m-d_H-i-s') . '.pdf';
        $path = "reports/{$filename}";
        
        Storage::disk('local')->put($path, $pdf->output());
        
        return storage_path("app/{$path}");
    }

    public function generateEquipmentHistoryReport(int $productSerialId): string
    {
        $productSerial = \App\Models\ProductSerial::with([
            'product',
            'organization',
            'branch',
            'tickets' => function ($query) {
                $query->where('status', \App\Enum\TicketStatusEnum::COMPLETED)
                    ->orderBy('completed_at', 'desc');
            }
        ])->findOrFail($productSerialId);

        $equipmentHistory = \App\Models\EquipmentHistoryCache::where('product_serial_id', $productSerialId)->first();

        $data = [
            'productSerial' => $productSerial,
            'equipmentHistory' => $equipmentHistory,
            'tickets' => $productSerial->tickets,
        ];

        $pdf = Pdf::loadView('reports.equipment-history', $data);
        
        $filename = "equipment_history_{$productSerialId}_" . now()->format('Y-m-d_H-i-s') . '.pdf';
        $path = "reports/{$filename}";
        
        Storage::disk('local')->put($path, $pdf->output());
        
        return storage_path("app/{$path}");
    }

    public function generateBranchMetricsReport(int $branchId, array $filters = []): string
    {
        $branch = \App\Models\Branch::with(['organization'])->findOrFail($branchId);
        $metricsService = new MetricsService();
        $metrics = $metricsService->getBranchMetrics($branchId, $filters);

        $data = [
            'branch' => $branch,
            'metrics' => $metrics,
            'filters' => $filters,
            'generated_at' => now(),
        ];

        $pdf = Pdf::loadView('reports.branch-metrics', $data);
        
        $filename = "branch_metrics_{$branchId}_" . now()->format('Y-m-d_H-i-s') . '.pdf';
        $path = "reports/{$filename}";
        
        Storage::disk('local')->put($path, $pdf->output());
        
        return storage_path("app/{$path}");
    }
}
