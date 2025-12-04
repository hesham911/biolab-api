<?php

namespace App\Services\V1;

use App\Models\ReceivedByOption;
use App\Models\Ticket;
use App\Models\TicketVisit;
use misterspelik\LaravelPdf\Facades\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Intervention\Image\Laravel\Facades\Image;

class PdfReportService
{
    public function generateTicketReport(Ticket $ticket, TicketVisit $visit): string
    {
        // Process signature images to make them compatible with mPDF
        $engineerSigData = null;
        $customerSigData = null;
        
//        $engineerSig = $visit->getEngineerSignature();
//        if ($engineerSig) {
//            $sigPath = $engineerSig->getSignaturePath();
//            if ($sigPath && file_exists($sigPath)) {
//                // Resize and convert to JPEG
//                $img = Image::read($sigPath);
//                $img->scale(width: 200);
//                $tempJpg = storage_path('app/public/tmp/eng_sig_' . $visit->id . '.jpg');
//                $img->toJpeg(90)->save($tempJpg);
//                $engineerSigData = $tempJpg;
//            }
//        }
        
        $customerSig = $visit->getInstrumentUserSignature();
        if ($customerSig) {
            $sigPath = $customerSig->getSignaturePath();
            if ($sigPath && file_exists($sigPath)) {
                // Resize and convert to JPEG
                $img = Image::read($sigPath);
                $img->scale(width: 200);
                $tempJpg = storage_path('app/public/tmp/cust_sig_' . $visit->id . '.jpg');
                $img->toJpeg(90)->save($tempJpg);
                $customerSigData = $tempJpg;
            }
        }
        
        // Get all ReceivedByOption for the report
        $allReceivedByOptions = ReceivedByOption::query()
            ->where('is_active', true)
            ->orderBy('options_en')
            ->orderBy('options_ar')
            ->get(['id', 'options_en', 'options_ar']);

        // Get selected option IDs from report form
        $selectedOptionIds = $visit->reportForm?->received_by ?? [];

        // Get manufacturer logo path
        $manufacturerLogoPath = null;
        if ($ticket->productSerial?->product?->manufacturer) {
            $manufacturer = $ticket->productSerial->product->manufacturer;
            $logoMedia = $manufacturer->getFirstMedia('images');
            if ($logoMedia) {
                // Get the full path to the file
                $manufacturerLogoPath = $logoMedia->getPath();
                // If path doesn't exist, try to get URL and convert to path
                if (!file_exists($manufacturerLogoPath)) {
                    $logoUrl = $manufacturer->getFirstMediaUrl('images');
                    if ($logoUrl) {
                        $parsedPath = parse_url($logoUrl, PHP_URL_PATH);
                        if ($parsedPath) {
                            // Try public path first
                            $manufacturerLogoPath = public_path($parsedPath);
                            // If not found, try storage path
                            if (!file_exists($manufacturerLogoPath)) {
                                $manufacturerLogoPath = storage_path('app/public' . $parsedPath);
                            }
                            // If still not found, use URL (for remote storage or CDN)
                            if (!file_exists($manufacturerLogoPath)) {
                                $manufacturerLogoPath = $logoUrl;
                            }
                        }
                    }
                }
            }
        }

        $data = [
            'ticket' => $ticket->load([
                'customer.employee',
                'productSerial.product.manufacturer',
                'assignedEngineer.employee',
                'assignedBranch.city',
                'assignedBranch.state',
                'clientRequestDetails'
            ]),
            'visit' => $visit->load([
                'reportForm',
                'signatures'
            ]),
            'reportForm' => $visit->reportForm,
            'allReceivedByOptions' => $allReceivedByOptions,
            'selectedOptionIds' => $selectedOptionIds,
            'signatures' => [
                'engineer' => $visit->getEngineerSignature(),
                'customer' => $visit->getInstrumentUserSignature(),
            ],
            //'engineerSigImage' => $engineerSigData,
            'customerSigImage' => $customerSigData,
            'manufacturerLogoPath' => $manufacturerLogoPath,
            'isoText' => '', // ISO text - can be added from config or database if needed
        ];

        $pdf = Pdf::loadView('reports.ticket-report', $data);

        $filename = "ticket_{$ticket->id}_visit_{$visit->visit_no}.pdf";
        $tempPath = "tmp/{$filename}";

        // Ensure tmp directory exists
        if (!Storage::disk('public')->exists('tmp')) {
            Storage::disk('public')->makeDirectory('tmp');
        }

        // Save to temp location first
        $written = Storage::disk('public')->put($tempPath, $pdf->output());
        $absolutePath = storage_path("app/public/{$tempPath}");

        if (!$written || !file_exists($absolutePath)) {
            throw new \RuntimeException('Failed to generate ticket PDF report');
        }

        return $absolutePath;
    }

    public function generateEquipmentHistoryReport(int $productSerialId): string
    {
        $productSerial = \App\Models\ProductSerial::with([
            'product',
            'organization',
            'branch',
            'tickets' => function ($query) {
                $query->where('status', \App\Enum\TicketStatusEnum::COMPLETE)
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

        // Ensure directory exists
        if (!Storage::disk('public')->exists('reports')) {
            Storage::disk('public')->makeDirectory('reports');
        }

        $written = Storage::disk('public')->put($path, $pdf->output());
        $absolutePath = storage_path("app/public/{$path}");

        if (!$written || !file_exists($absolutePath)) {
            throw new \RuntimeException('Failed to generate equipment history PDF report');
        }

        return $absolutePath;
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

        // Ensure directory exists
        if (!Storage::disk('public')->exists('reports')) {
            Storage::disk('public')->makeDirectory('reports');
        }

        $written = Storage::disk('public')->put($path, $pdf->output());
        $absolutePath = storage_path("app/public/{$path}");

        if (!$written || !file_exists($absolutePath)) {
            throw new \RuntimeException('Failed to generate branch metrics PDF report');
        }

        return $absolutePath;
    }

    public function streamBranchMetricsReport(int $branchId, array $filters = []): StreamedResponse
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
        return response()->stream(function () use ($pdf) {
            echo $pdf->output();
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
            'Cache-Control' => 'public, must-revalidate, max-age=0',
            'Pragma' => 'public',
            'Expires' => '0',
        ]);
    }

    public function canGenerateBranchMetrics(int $branchId, array $filters = []): bool
    {
        // Basic check: branch exists and there is at least 1 ticket in scope
        $branch = \App\Models\Branch::find($branchId);
        if (!$branch) return false;

        $query = \App\Models\Ticket::where('assigned_branch_id', $branchId);
        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        return $query->exists();
    }
}
