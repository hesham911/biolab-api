<?php

namespace App\Http\Requests\V1\Product;

use App\Trait\ApiResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class StoreProductSerialRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => [
                'bail', 'required', 'integer', 'exists:products,id',
            ],
            'serial_number' => [
                'bail', 'required', 'string', 'max:255',
                Rule::unique('product_serials', 'serial_number')
                    ->whereNull('deleted_at'),
            ],
            'warranty_start_at' => [
                'bail', 'required', 'date', 'date_format:Y-m-d',
            ],
            'operating_date' => [
                'bail', 'required', 'date', 'date_format:Y-m-d',
            ],
            'warranty_end_at' => [
                'bail', 'required', 'date', 'date_format:Y-m-d', 'after_or_equal:warranty_start_at',
            ],
        ];
    }

    public function prepareForValidation(): void
    {
        $serial = $this->input('serial_number');

        $this->merge([
            'product_id'        => $this->input('product_id'),
            'serial_number'     => is_string($serial) ? mb_strtoupper(trim($serial)) : $serial,
            'warranty_start_at' => $this->input('warranty_start_at'),
            'warranty_end_at'   => $this->input('warranty_end_at'),
            'operating_date'    => $this->input('operating_date'),
        ]);
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return trans('products_serials.validation');
    }

    public function attributes(): array
    {
        return trans('products_serials.attributes');
    }
}
