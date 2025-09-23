<?php

namespace App\Http\Requests\V1\Product;

use App\Trait\ApiResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class UpdateProductSerialRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->getSerialId();

        // قاعدة الـ unique مع تجاهل السجل الحالي
        $uniqueSerial = Rule::unique('product_serials', 'serial_number');

        // لو جدول product_serials فيه soft deletes خلّي التحقق يتجاهل المحذوفين
        // احذف السطر التالي لو مفيش deleted_at
        $uniqueSerial = $uniqueSerial->whereNull('deleted_at');

        // تجاهل السجل الحالي
        if ($id) {
            $uniqueSerial = $uniqueSerial->ignore($id);
        }

        // نبني القواعد
        $rules = [
//            'product_id' => [
//                'sometimes', 'integer', 'exists:products,id',
//            ],
            'serial_number' => [
                'sometimes', 'string', 'max:255',
                $uniqueSerial,
            ],
            'warranty_start_at' => [
                'sometimes', 'date', 'date_format:Y-m-d',
            ],
            'warranty_end_at' => [
                'sometimes', 'date', 'date_format:Y-m-d',
            ],
            'operating_date' => [
                'sometimes', 'date', 'date_format:Y-m-d',
            ],
        ];

        if ($this->filled('warranty_start_at')) {
            $rules['warranty_end_at'][] = 'after_or_equal:warranty_start_at';
        }

        return $rules;
    }

    public function prepareForValidation(): void
    {
        $serial = $this->input('serial_number');

        $this->merge([
            'product_id'        => $this->input('product_id'),
            'serial_number'     => is_string($serial) ? trim($serial) : $serial,
            'warranty_start_at' => $this->input('warranty_start_at'),
            'warranty_end_at'   => $this->input('warranty_end_at'),
            'operating_date'    => $this->input('operating_date'),
        ]);
    }

    protected function failedValidation(Validator $validator)
    {
        // نحافظ على نفس شكل الريسبونس الموحد عندك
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

    protected function getSerialId(): ?int
    {
        $val = $this->route('productSerial');

        // Model binding
        if (is_object($val) && isset($val->id)) {
            return $val->id; // ما نحولوش لـ int عشان يدعم UUID كمان
        }

        // قيمة رقمية مباشرة
        if (is_numeric($val)) {
            return (int) $val;
        }

        // UUID/ULID كـ string
        return (is_string($val) && $val !== '') ? $val : null;
    }
}
