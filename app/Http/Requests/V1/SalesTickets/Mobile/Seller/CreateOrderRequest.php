<?php

namespace App\Http\Requests\V1\SalesTickets\Mobile\Seller;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'type' => ['required', 'string', 'in:biolab,exhibition'],
            'exhibition_id' => ['nullable', 'integer', 'exists:exhibitions,id', 'required_if:type,exhibition'],
            'stocker_id' => ['nullable', 'integer', 'exists:stockers,id', 'required_if:type,biolab'],
            'priority' => ['nullable', 'in:normal,urgent'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}
