<?php

namespace App\Http\Requests\V1\Dashboard\Reports;

use App\Services\V1\Reports\CustomerMaintenanceSummaryReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for the Customer Maintenance Summary report and its per-customer
 * details export. Unlike the details-only report, NO customer is required —
 * the page opens on every client organization.
 */
class CustomerMaintenanceSummaryReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            // BioLab/vendor branch, reached through branches.biolab_branch_id.
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            // Both keys carry organizations.id — never customers.id.
            'customer_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'warranty_status' => ['nullable', 'string', Rule::in([
                CustomerMaintenanceSummaryReportService::WARRANTY_ALL,
                CustomerMaintenanceSummaryReportService::WARRANTY_PARTIAL,
                CustomerMaintenanceSummaryReportService::WARRANTY_OUT,
                CustomerMaintenanceSummaryReportService::NA,
            ])],
            // Details-scoped filters, forwarded by the Download Details button.
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'product_serial_id' => ['nullable', 'integer', 'exists:product_serials,id'],
            'serial_no' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية',
        ];
    }

    /**
     * Filters for the summary list/export.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->only([
            'from_date',
            'to_date',
            'branch_id',
            'customer_id',
            'organization_id',
            'search',
            'warranty_status',
        ]);
    }

    /**
     * Filters for the per-customer details export. The organization comes from
     * the route, so any customer_id/organization_id query param is dropped
     * here to keep the route the single source of truth.
     *
     * @return array<string, mixed>
     */
    public function detailFilters(): array
    {
        return $this->only([
            'from_date',
            'to_date',
            'branch_id',
            'product_id',
            'product_serial_id',
            'serial_no',
        ]);
    }
}
