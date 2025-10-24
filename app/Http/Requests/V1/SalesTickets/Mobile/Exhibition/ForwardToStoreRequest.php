<?php

namespace App\Http\Requests\V1\SalesTickets\Mobile\Exhibition;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ForwardToStoreRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'stocker_id' => ['nullable','sometimes','integer','exists:stockers,id'],
            'status'    =>['required','string','in:to_store,on_hold'],
            'note' => ['nullable','sometimes','string','max:2000'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}


