<?php

namespace App\Http\Requests\V1\SalesTickets\Mobile\Exhibition;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ForwardToStoreRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Required when the order actually moves to the store: an order may
            // never enter to_store without a stocker to receive it.
            'stocker_id' => ['nullable', 'integer', 'exists:stockers,id', 'required_if:status,to_store'],
            'status' => ['required', 'string', 'in:to_store,on_hold'],
            'note' => ['nullable', 'sometimes', 'string', 'max:2000'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}
