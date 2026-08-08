<?php

namespace App\Http\Requests\V1\Product;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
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
            // Optional: clearing the serial number is a valid operation, the
            // unit stays identified by `product_serials.id`.
            'serial_number' => [
                'sometimes', 'nullable', 'string', 'max:255',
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
        $data = [];

        if ($this->has('product_id')) {
            $data['product_id'] = $this->input('product_id');
        }

        if ($this->has('serial_number')) {
            $serial = $this->input('serial_number');

            if (is_string($serial)) {
                $serial = trim($serial);
                // Never persist ''. A blank serial is NULL, which the unique
                // index tolerates any number of times.
                $serial = $serial === '' ? null : $serial;
            }

            $data['serial_number'] = $serial;
        }

        if ($this->has('warranty_start_at')) {
            $data['warranty_start_at'] = $this->input('warranty_start_at');
        }

        if ($this->has('warranty_end_at')) {
            $data['warranty_end_at'] = $this->input('warranty_end_at');
        }

        if ($this->has('operating_date')) {
            $data['operating_date'] = $this->input('operating_date');
        }

        if (! empty($data)) {
            $this->merge($data);
        }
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
