<?php

namespace App\Http\Requests\V1\SalesTickets\Dashboard;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class AssignDeliveryRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'delivery_id' => ['required','integer','exists:deliveries,id'],
            'note' => ['nullable','string','max:2000'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}


