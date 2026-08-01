<?php

namespace App\Http\Requests\V1\SalesTickets\Mobile\Stock;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ForwardToDeliveryRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Required: forwarding to delivery without a delivery agent left the
            // order unassigned and raised a TypeError in the workflow service.
            'delivery_id' => ['required', 'integer', 'exists:deliveries,id'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}
