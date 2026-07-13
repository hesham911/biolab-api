<?php

namespace App\Http\Requests\V1\MobileApps\Engineers\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class CreatePeriodicTicketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id' => 'required|exists:customers,id',
            'product_serial_id' => 'required|exists:product_serials,id',
            'priority' => 'sometimes|in:normal,urgent',
            'notes' => 'sometimes|string',

            // Report form fields
            'job_completed' => 'required|boolean',
            'instrument_working' => 'required|integer|in:0,1,2',
            'description' => 'required|string',

            // Materials / spare parts (canonical, manually entered by engineer)
            'materials' => 'sometimes|array|max:50',
            'materials.*' => 'array',
            'materials.*.part_no' => 'nullable|string|max:255',
            'materials.*.manufacturing_no' => 'nullable|string|max:255',
            'materials.*.description' => 'required|string|max:1000',
            'materials.*.qty' => 'required|integer|min:1',

            'alarm_code' => 'nullable|string|max:255',
            'alarm_description' => 'nullable|string',
            'action' => 'required|string',
            'note' => 'nullable|string',
            'received_by' => 'required|array|min:1',
            'received_by.*' => 'required|exists:received_by_options,id',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'Please select a customer.',
            'customer_id.exists' => 'The selected customer is invalid.',
            'product_serial_id.required' => 'Please select the equipment for maintenance.',
            'product_serial_id.exists' => 'The selected equipment is invalid.',

            // Report form messages
            'job_completed.required' => 'Please indicate if the job was completed.',
            'job_completed.boolean' => 'Job completed must be true or false.',
            'instrument_working.required' => 'Please indicate if the instrument is working.',
            'instrument_working.integer' => 'Instrument working must be 0 (not working), 1 (working), or 2 (under test).',
            'instrument_working.in' => 'Instrument working must be 0 (not working), 1 (working), or 2 (under test).',
            'description.required' => 'Please provide a description of the maintenance.',
            'description.max' => 'Description must not exceed 1000 characters.',
            'materials.array' => 'Materials must be a list of spare part items.',
            'materials.max' => 'A report cannot contain more than 50 spare part items.',
            'materials.*.description.required' => 'Each spare part must include a description.',
            'materials.*.qty.required' => 'Each spare part must include a quantity.',
            'materials.*.qty.integer' => 'Spare part quantity must be a whole number.',
            'materials.*.qty.min' => 'Spare part quantity must be at least 1.',
            'action.required' => 'Please describe the actions taken.',
            'action.max' => 'Action description must not exceed 1000 characters.',
            'received_by.required' => 'Please select at least one received by option.',
            'received_by.array' => 'Received by must be a list of options.',
            'received_by.min' => 'Please select at least one received by option.',
            'received_by.*.required' => 'Each received by option must be valid.',
            'received_by.*.exists' => 'One or more selected received by options are invalid.',
        ];
    }
}
