<?php

namespace App\Http\Requests\V1\Product;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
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
            // Optional: a warehouse unit may physically carry no printed
            // serial. It is still uniquely identified by `product_serials.id`.
            'serial_number' => [
                'bail', 'nullable', 'string', 'max:255',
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
        $this->merge([
            'product_id' => $this->input('product_id'),
            'serial_number' => $this->normalizedSerialNumber(),
            'warranty_start_at' => $this->input('warranty_start_at'),
            'warranty_end_at' => $this->input('warranty_end_at'),
            'operating_date' => $this->input('operating_date'),
        ]);
    }

    /**
     * A blank serial is stored as NULL, never as an empty string: '' would
     * collide with itself under the unique index on the second blank unit.
     */
    protected function normalizedSerialNumber(): ?string
    {
        $serial = $this->input('serial_number');

        if (! is_string($serial)) {
            return null;
        }

        $serial = mb_strtoupper(trim($serial));

        return $serial === '' ? null : $serial;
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
