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
        return $this->user()->hasRole('engineer');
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
            'scheduled_for' => 'sometimes|date|after_or_equal:today',
            'notes' => 'sometimes|string|max:1000',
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
            'scheduled_for.date' => 'Please provide a valid date for scheduling.',
            'scheduled_for.after_or_equal' => 'Scheduled date must be today or in the future.',
        ];
    }
}