<?php

namespace App\Http\Requests\V1\Dashboard\Reports;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters for the Manufacturer Maintenance Summary report and its
 * per-manufacturer details export. No manufacturer is required — the page
 * opens on every manufacturer that has maintenance activity.
 *
 * This is an aggregated management report, so it deliberately supports only
 * the four management-level filters below. Operation-level filters
 * (customer/organization, customer-name search, serial_no, received_by_option)
 * belong to the detail reports and are NOT accepted here — passing them has no
 * effect on either the summary or the details export.
 */
class ManufacturerMaintenanceSummaryReportRequest extends FormRequest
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
            'manufacturer_id' => ['nullable', 'integer', 'exists:manufacturers,id'],
            // BioLab/vendor branch that serviced the ticket.
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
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
            'manufacturer_id',
            'branch_id',
        ]);
    }

    /**
     * Filters for the per-manufacturer details export. The manufacturer comes
     * from the route, so `manufacturer_id` is dropped here to keep the route
     * the single source of truth.
     *
     * @return array<string, mixed>
     */
    public function detailFilters(): array
    {
        return $this->only([
            'from_date',
            'to_date',
            'branch_id',
        ]);
    }
}
