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
            'mat_no' => 'sometimes|string|max:255',// TODO:- make it as text not string
            'description' => 'sometimes|string|max:1000',
            'quantity' => 'sometimes|integer|min:1',
            
            // Step 3: Alarm and action
            'alarm_code' => 'required|string|max:255',// TODO:- make it as text not string
            'alarm_description' => 'sometimes|string|max:1000',
            'action' => 'required|string|max:1000',
            'note' => 'sometimes|string|max:1000',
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
            'alarm_code.required' => 'Please provide the alarm code.',
            'action.required' => 'Please describe the action taken.',
        ];
    }
}