<?php

namespace App\Services\V1;

use App\Models\ReceivedByOption;
use App\Models\Ticket;
use App\Models\TicketReportSignature;
use App\Models\TicketVisit;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;
use misterspelik\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PdfReportService
{
    /**
     * Resize a signature to 200px wide and convert it to JPEG so mPDF renders
     * it reliably (mPDF handles PNG alpha channels poorly).
     *
     * Returns null when there is no signature or the stored file is missing, so
     * report generation never fails on a missing or absent signature.
     */
    private function prepareSignatureImage(?TicketReportSignature $signature, string $filenamePrefix): ?string
    {
        if (! $signature) {
            return null;
        }

        $sigPath = $signature->getSignaturePath();
        if (! $sigPath || ! file_exists($sigPath)) {
            return null;
        }

        // Unique per generation attempt so concurrent renders of the same
        // visit can never read or overwrite each other's temp image.
        $tempJpg = storage_path('app/public/tmp/'.$filenamePrefix.'_'.Str::random(16).'.jpg');

        // Intervention writes to the absolute path, so ensure that exact
        // directory exists rather than the Storage-disk equivalent.
        File::ensureDirectoryExists(dirname($tempJpg));

        $img = Image::read($sigPath);
        $img->scale(width: 200);
        $img->toJpeg(90)->save($tempJpg);

        return $tempJpg;
    }

    /**
     * The nine service-type checkboxes on the official quality form, keyed by
     * their canonical slug, resolved purely from the selected received_by
     * options (dashboard-managed — never derived from ticket type).
     *
     * An option matches a box via its `code` column when set, otherwise via a
     * slug of its English label. Two dashboard labels map onto renamed boxes
     * on the official form: "service" → repair and "Visit" → Visit for Qua.
     *
     * @param  array<int, int|string>  $selectedOptionIds
     * @return array<string, bool>
     */
    private function resolveServiceTypes(array $selectedOptionIds): array
    {
        $boxes = array_fill_keys([
            'warranty', 'full_service', 'on_call', 'repair', 'emergency_call',
            'visit_for_qua', 'installation', 'ppm', 'workshop',
        ], false);

        if (empty($selectedOptionIds)) {
            return $boxes;
        }

        $aliases = [
            'service' => 'repair',
            'visit' => 'visit_for_qua',
        ];

        $selected = ReceivedByOption::query()
            ->whereIn('id', $selectedOptionIds)
            ->get();

        foreach ($selected as $option) {
            $slug = $option->code
                ?: Str::slug($option->getRawOriginal('options_en') ?? $option->label ?? '', '_');
            $slug = $aliases[$slug] ?? $slug;

            if (array_key_exists($slug, $boxes)) {
                $boxes[$slug] = true;
            }
        }

        return $boxes;
    }

    /**
     * Customer-satisfaction checkbox flags from the customer signature rating:
     * 5 = Excellent, 4 = Very good, 3 = Good, 1-2 = Not good, null = none.
     *
     * @return array<string, bool>
     */
    private function resolveSatisfaction(?int $rating): array
    {
        return [
            'excellent' => $rating === 5,
            'very_good' => $rating === 4,
            'good' => $rating === 3,
            'not_good' => $rating !== null && $rating <= 2,
        ];
    }

    /**
     * The pending-signature notice for a visit, or null when both the engineer
     * and the customer have signed. Derived from the stored signature roles.
     */
    public function pendingSignatureNotice(TicketVisit $visit): ?string
    {
        $pending = array_map(
            fn (\App\Enum\SignatureRoleEnum $role): string => $role->value,
            $visit->getPendingSignatureRoles()
        );

        if (empty($pending)) {
            return null;
        }

        $key = count($pending) === 2
            ? 'both'
            : $pending[0];

        return __('tickets.report.pending_signatures.'.$key);
    }

    public function generateTicketReport(Ticket $ticket, TicketVisit $visit): string
    {
        // Process signature images to make them compatible with mPDF
        $customerSigData = $this->prepareSignatureImage($visit->getInstrumentUserSignature(), 'cust_sig_'.$visit->id);
        $engineerSigData = $this->prepareSignatureImage($visit->getEngineerSignature(), 'eng_sig_'.$visit->id);

        // Temp signature images are cleaned up once mPDF has embedded them.
        $tempImages = array_filter([$customerSigData, $engineerSigData]);

        try {
            return $this->renderTicketReport(
                $ticket,
                $visit,
                $customerSigData,
                $engineerSigData
            );
        } finally {
            foreach ($tempImages as $tempImage) {
                if (is_string($tempImage) && file_exists($tempImage)) {
                    @unlink($tempImage);
                }
            }
        }
    }

    /**
     * Render the ticket report to a validated temporary PDF file and return its
     * absolute path. The caller owns the returned file and must remove it.
     */
    private function renderTicketReport(
        Ticket $ticket,
        TicketVisit $visit,
        ?string $customerSigData,
        ?string $engineerSigData
    ): string {

        // Get all ReceivedByOption for the report
        $allReceivedByOptions = ReceivedByOption::query()
            ->where('is_active', true)
            ->orderBy('options_en')
            ->orderBy('options_ar')
            ->get(['id', 'options_en', 'options_ar']);

        // Get selected option IDs from report form
        $selectedOptionIds = $visit->reportForm?->received_by ?? [];

        // Service-type checkbox flags for the quality template, driven purely
        // by the selected received_by options (dashboard-managed).
        $serviceTypes = $this->resolveServiceTypes($selectedOptionIds);

        // Get manufacturer logo path and name
        $manufacturerLogoPath = null;
        $manufacturerName = null;
        if ($ticket->productSerial?->product?->manufacturer) {
            $manufacturer = $ticket->productSerial->product->manufacturer;
            $manufacturerName = $manufacturer->name_en ?? $manufacturer->name_ar ?? null;
            $logoMedia = $manufacturer->getFirstMedia('images');
            if ($logoMedia) {
                // Get the full path to the file
                $manufacturerLogoPath = $logoMedia->getPath();
                // If path doesn't exist, try to get URL and convert to path
                if (! file_exists($manufacturerLogoPath)) {
                    $logoUrl = $manufacturer->getFirstMediaUrl('images');
                    if ($logoUrl) {
                        $parsedPath = parse_url($logoUrl, PHP_URL_PATH);
                        if ($parsedPath) {
                            // Try public path first
                            $manufacturerLogoPath = public_path($parsedPath);
                            // If not found, try storage path
                            if (! file_exists($manufacturerLogoPath)) {
                                $manufacturerLogoPath = storage_path('app/public'.$parsedPath);
                            }
                            // If still not found, use URL (for remote storage or CDN)
                            if (! file_exists($manufacturerLogoPath)) {
                                $manufacturerLogoPath = $logoUrl;
                            }
                        }
                    }
                }
            }
        }

        // Prepare instrument working status flags
        $reportForm = $visit->reportForm;
        $instrumentWorking = $reportForm?->instrument_working ?? null;
        $instrumentStatus = [
            'isWorking' => $instrumentWorking && $instrumentWorking->value === 1,
            'isUnderTest' => $instrumentWorking && $instrumentWorking->value === 2,
            'isNotWorking' => $instrumentWorking && $instrumentWorking->value === 0,
        ];

        // Calculate work hours
        $workHoursData = [
            'formatted' => null,
            'startTime' => null,
            'endTime' => null,
        ];
        if ($visit->started_at && $visit->ended_at) {
            $startTime = $visit->started_at;
            $endTime = $visit->ended_at;
            $workHoursData['startTime'] = $startTime->format('H:i');
            $workHoursData['endTime'] = $endTime->format('H:i');
            $diffInMinutes = $startTime->diffInMinutes($endTime);
            $hours = floor($diffInMinutes / 60);
            $minutes = $diffInMinutes % 60;
            $workHoursData['formatted'] = sprintf('%02d:%02d', $hours, $minutes);
        }

        // Get materials summary
        $materials = $reportForm?->getMaterialsSummary() ?? [];

        // Prepare customer signature data - always show customer name even if no signature
        $customerSig = $visit->getInstrumentUserSignature();
        $customerData = [
            'organization_name' => $ticket->customer?->organization?->name_en ?? $ticket->customer?->organization?->name_en ?? '-',
            'name' => $customerSig?->name ?? '-',
            'date' => $customerSig?->created_at ? $customerSig->created_at->format('d-m-Y') : '-',
        ];

        // Prepare engineer signature data. When the engineer has signed, the
        // signed name and date take precedence; otherwise fall back to the
        // assigned engineer so unsigned reports render exactly as before.
        $engineerSig = $visit->getEngineerSignature();
        $engineerData = [
            'name' => $engineerSig?->name ?? $ticket->assignedEngineer?->employee?->name ?? '-',
            'date' => $engineerSig?->created_at
                ? BusinessTime::display($engineerSig->created_at)->format('Y-m-d')
                : BusinessTime::now()->format('Y-m-d'),
        ];

        // Get report creation date
        $reportCreatedAt = $reportForm?->created_at ?? $visit->created_at ?? now();

        $data = [
            'ticket' => $ticket->load([
                'customer.employee',
                'productSerial.product.manufacturer',
                'assignedEngineer.employee',
                'assignedBranch.city',
                'assignedBranch.state',
                'clientRequestDetails',
            ]),
            'visit' => $visit->load([
                'reportForm',
                'signatures',
            ]),
            'reportForm' => $reportForm,
            'allReceivedByOptions' => $allReceivedByOptions,
            'selectedOptionIds' => $selectedOptionIds,
            'customerSigImage' => $customerSigData,
            'engineerSigImage' => $engineerSigData,
            'manufacturerLogoPath' => $manufacturerLogoPath,
            'manufacturerName' => $manufacturerName,
            'instrumentStatus' => $instrumentStatus,
            'workHours' => $workHoursData,
            'materials' => $materials,
            'customerData' => $customerData,
            'engineerData' => $engineerData,
            'reportCreatedAt' => $reportCreatedAt,
            'isoText' => '', // ISO text - can be added from config or database if needed
            'serviceReportNo' => $reportCreatedAt->format('Ymd').'-'.$ticket->id,
            'installationDate' => $ticket->productSerial?->operating_date?->format('d/m/Y'),
            'serviceTypes' => $serviceTypes,
            'satisfaction' => $this->resolveSatisfaction($customerSig?->rating),
            'pendingSignatureNotice' => $this->pendingSignatureNotice($visit),
        ];

        // Register Arabic fonts for mPDF using instanceConfigurator
        $cairoRegular = public_path('fonts/cairo/Cairo/static/Cairo-Regular.ttf');
        $cairoBold = public_path('fonts/cairo/Cairo/static/Cairo-Bold.ttf');
        $cairoBlack = public_path('fonts/cairo/Cairo/static/Cairo-Black.ttf');

        $template = config('reports.ticket_template', 'reports.ticket-report');
        $pageConfig = config("reports.templates.{$template}", ['format' => 'A4']);

        $config = array_merge(['mode' => 'utf-8'], $pageConfig);

        if (file_exists($cairoRegular)) {
            $config['instanceConfigurator'] = function ($mpdf) use ($cairoRegular, $cairoBold, $cairoBlack) {
                // Register Cairo font with all weights
                $mpdf->fontdata['cairoCustom'] = [
                    'R' => $cairoRegular,
                    'B' => $cairoBold,
                    'black' => $cairoBlack,
                ];
                // Set as default font
                $mpdf->default_font = 'cairoCustom';
                // Enable Arabic script support
                $mpdf->autoScriptToLang = true;
                $mpdf->autoLangToFont = true;
            };
        }

        $pdf = Pdf::loadView($template, $data, [], $config);

        // Unique per attempt: two concurrent generations for the same visit must
        // never share a temp path.
        $filename = "ticket_{$ticket->id}_visit_{$visit->visit_no}_".Str::random(16).'.pdf';
        $tempPath = "tmp/{$filename}";

        // Ensure tmp directory exists
        if (! Storage::disk('public')->exists('tmp')) {
            Storage::disk('public')->makeDirectory('tmp');
        }

        // Save to temp location first
        $written = Storage::disk('public')->put($tempPath, $pdf->output());
        $absolutePath = storage_path("app/public/{$tempPath}");

        self::assertValidPdf($absolutePath, (bool) $written);

        return $absolutePath;
    }

    /**
     * Guard that a freshly rendered PDF is present, readable, non-empty and
     * actually a PDF, so a corrupt render can never replace a good stored file.
     *
     * Static so the failure-safe replacement flow validates the real file even
     * when the service itself is swapped for a test double.
     */
    public static function assertValidPdf(string $absolutePath, bool $written = true): void
    {
        if (! $written || ! file_exists($absolutePath) || ! is_readable($absolutePath)) {
            throw new \RuntimeException('Failed to generate ticket PDF report');
        }

        if (filesize($absolutePath) === 0) {
            throw new \RuntimeException('Generated ticket PDF report is empty');
        }

        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Generated ticket PDF report is not readable');
        }

        $header = fread($handle, 5);
        fclose($handle);

        if ($header !== '%PDF-') {
            throw new \RuntimeException('Generated ticket PDF report is not a valid PDF');
        }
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
            },
        ])->findOrFail($productSerialId);

        $equipmentHistory = \App\Models\EquipmentHistoryCache::where('product_serial_id', $productSerialId)->first();

        $data = [
            'productSerial' => $productSerial,
            'equipmentHistory' => $equipmentHistory,
            'tickets' => $productSerial->tickets,
        ];

        $pdf = Pdf::loadView('reports.equipment-history', $data);

        $filename = "equipment_history_{$productSerialId}_".now()->format('Y-m-d_H-i-s').'.pdf';
        $path = "reports/{$filename}";

        // Ensure directory exists
        if (! Storage::disk('public')->exists('reports')) {
            Storage::disk('public')->makeDirectory('reports');
        }

        $written = Storage::disk('public')->put($path, $pdf->output());
        $absolutePath = storage_path("app/public/{$path}");

        if (! $written || ! file_exists($absolutePath)) {
            throw new \RuntimeException('Failed to generate equipment history PDF report');
        }

        return $absolutePath;
    }

    public function generateBranchMetricsReport(int $branchId, array $filters = []): string
    {
        $branch = \App\Models\Branch::with(['organization'])->findOrFail($branchId);
        $metricsService = new MetricsService;
        $metrics = $metricsService->getBranchMetrics($branchId, $filters);

        $data = [
            'branch' => $branch,
            'metrics' => $metrics,
            'filters' => $filters,
            'generated_at' => now(),
        ];

        $pdf = Pdf::loadView('reports.branch-metrics', $data);

        $filename = "branch_metrics_{$branchId}_".now()->format('Y-m-d_H-i-s').'.pdf';
        $path = "reports/{$filename}";

        // Ensure directory exists
        if (! Storage::disk('public')->exists('reports')) {
            Storage::disk('public')->makeDirectory('reports');
        }

        $written = Storage::disk('public')->put($path, $pdf->output());
        $absolutePath = storage_path("app/public/{$path}");

        if (! $written || ! file_exists($absolutePath)) {
            throw new \RuntimeException('Failed to generate branch metrics PDF report');
        }

        return $absolutePath;
    }

    public function streamBranchMetricsReport(int $branchId, array $filters = []): StreamedResponse
    {
        $branch = \App\Models\Branch::with(['organization'])->findOrFail($branchId);
        $metricsService = new MetricsService;
        $metrics = $metricsService->getBranchMetrics($branchId, $filters);

        $data = [
            'branch' => $branch,
            'metrics' => $metrics,
            'filters' => $filters,
            'generated_at' => now(),
        ];

        $pdf = Pdf::loadView('reports.branch-metrics', $data);

        $filename = "branch_metrics_{$branchId}_".now()->format('Y-m-d_H-i-s').'.pdf';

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
        if (! $branch) {
            return false;
        }

        $query = \App\Models\Ticket::where('assigned_branch_id', $branchId);
        if (isset($filters['date_from'])) {
            $query->whereBusinessDateFrom('created_at', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereBusinessDateTo('created_at', $filters['date_to']);
        }

        return $query->exists();
    }
}
