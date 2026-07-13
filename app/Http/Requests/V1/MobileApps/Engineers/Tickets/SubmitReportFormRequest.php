<?php

namespace App\Http\Requests\V1\MobileApps\Engineers\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class SubmitReportFormRequest extends FormRequest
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
            // Step 1: Received by
            'received_by' => 'sometimes|array',
            'received_by.*' => 'exists:received_by_options,id',

            // Step 2: Job details
            'job_completed' => 'required|boolean',
            'instrument_working' => 'required|integer|in:0,1,2',

            // Materials / spare parts (canonical, manually entered by engineer)
            'materials' => 'sometimes|array|max:50',
            'materials.*' => 'array',
            'materials.*.part_no' => 'nullable|string|max:255',
            'materials.*.manufacturing_no' => 'nullable|string|max:255',
            'materials.*.description' => 'required|string|max:1000',
            'materials.*.qty' => 'required|integer|min:1',

            // Step 3: Alarm and action
            'alarm_code' => 'required|string|max:255', // TODO:- make it as text not string
            'alarm_description' => 'sometimes|string',
            'action' => 'required|string',
            'note' => 'sometimes|string',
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
            'received_by.array' => 'Received by must be an array of checklist option IDs.',
            'received_by.*.exists' => 'One or more selected received by options are invalid.',
            'job_completed.required' => 'Please indicate if the job was completed.',
            'job_completed.boolean' => 'Job completed must be true or false.',
            'instrument_working.required' => 'Please indicate if the instrument is working.',
            'instrument_working.integer' => 'Instrument working must be 0 (not working), 1 (working), or 2 (under test).',
            'instrument_working.in' => 'Instrument working must be 0 (not working), 1 (working), or 2 (under test).',
            'materials.array' => 'Materials must be a list of spare part items.',
            'materials.max' => 'A report cannot contain more than 50 spare part items.',
            'materials.*.description.required' => 'Each spare part must include a description.',
            'materials.*.description.max' => 'A spare part description may not exceed 1000 characters.',
            'materials.*.qty.required' => 'Each spare part must include a quantity.',
            'materials.*.qty.integer' => 'Spare part quantity must be a whole number.',
            'materials.*.qty.min' => 'Spare part quantity must be at least 1.',
            'materials.*.part_no.max' => 'BMID / catalog number may not exceed 255 characters.',
            'materials.*.manufacturing_no.max' => 'Manufacturing number may not exceed 255 characters.',
            'alarm_code.required' => 'Please provide the alarm code.',
            'action.required' => 'Please describe the action taken.',
        ];
    }
}
