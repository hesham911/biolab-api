<?php

namespace App\Http\Requests\V1\Dashboard\Reports;

use Illuminate\Foundation\Http\FormRequest;

class OperationalReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'engineer_id' => ['nullable', 'integer', 'exists:engineers,id'],
            // "Customer" in reports is the client organization (the dashboard
            // Customers page is /dashboard/organizations). customer_id is kept
            // for frontend compatibility but carries a client organization ID.
            'customer_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'product_serial_id' => ['nullable', 'integer', 'exists:product_serials,id'],
            'serial_no' => ['nullable', 'string', 'max:255'],
            'job_completed' => ['nullable', 'boolean'],
            'type' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'to_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون بعد أو يساوي تاريخ البداية',
        ];
    }

    /**
     * Filters used by the report query service.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->only([
            'from_date',
            'to_date',
            'branch_id',
            'engineer_id',
            'customer_id',
            'organization_id',
            'product_id',
            'product_serial_id',
            'serial_no',
            'job_completed',
            'type',
        ]);
    }
}
