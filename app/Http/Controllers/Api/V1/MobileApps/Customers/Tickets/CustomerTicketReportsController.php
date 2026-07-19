<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Customers\Tickets;

use App\Enum\SignatureRoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Customers\Tickets\AddCustomerSignatureRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketReportService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerTicketReportsController extends Controller
{
    use ApiResponse;

    public function __construct(
        private TicketReportService $reportService
    ) {
        //
    }

    /**
     * Customer adds their signature (instrument_user) to a visit.
     */
    public function addSignature(AddCustomerSignatureRequest $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        $data = $request->validated();

        try {
            $signature = $this->reportService->addSignature(
                $visit,
                SignatureRoleEnum::CUSTOMER,
                $data['name'],
                $request->file('signature'),
                'client_app',
                $data['rating'] ?? null,
                $data['rating_note'] ?? null
            );

            return $this->apiResponse(
                'success',
                'Signature added successfully',
                null,
                [
                    'signature' => $signature,
                    'ticket' => new TicketResource($ticket->fresh()),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return $this->apiResponse('error', $e->getMessage(), null, null, 409);
        }
    }

    /**
     * Get report form data for a visit (for customer view).
     */
    public function getReportForm(Request $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        $reportData = $this->reportService->getReportFormData($visit);

        return $this->apiResponse(
            'success',
            null,
            null,
            $reportData
        );
    }

    /**
     * Download PDF report for a visit (for customer).
     */
    public function downloadReport(Request $request, Ticket $ticket, TicketVisit $visit): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $media = $visit->getFirstMedia('report_pdf');

        if (! $media) {
            abort(404, 'Report not found');
        }

        return response()->download($media->getPath(), $media->name);
    }
}
