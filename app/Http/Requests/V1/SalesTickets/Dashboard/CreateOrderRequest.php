<?php

namespace App\Http\Requests\V1\SalesTickets\Dashboard;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'customer_id' => ['required','integer','exists:customers,id'],
            'branch_id' => ['nullable','integer','exists:branches,id'],
            'stocker_id' => ['required','integer','exists:stockers,id'],
            'priority' => ['nullable','in:normal,urgent'],
            'notes' => ['nullable','string','max:2000'],
            'items' => ['required','array','min:1'],
            'items.*.product_id' => ['required','integer','exists:products,id'],
            'items.*.product_serial_id' => ['required','integer','exists:product_serials,id'],
            'created_by_id' => ['nullable','integer','exists:users,id'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}


