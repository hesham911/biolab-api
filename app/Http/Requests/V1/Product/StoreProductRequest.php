<?php

namespace App\Http\Requests\V1\Product;

use App\Rules\StrictImage;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name_en'         => ['required', 'string', 'max:255', 'regex:/^[A-Za-z ]+$/'],
            'name_ar'         => ['required', 'string', 'max:255'],

            'description_en'  => ['required', 'string', 'regex:/^[A-Za-z ]+$/'],
            'description_ar'  => ['required', 'string'],
            'price'           =>['required','min:1'],
            'is_active'       =>['nullable','boolean'],
            'image'           => ['required', new StrictImage()],
        ];
    }

    public function prepareForValidation(): void
    {
        $nameEn = is_string($this->name_en ?? null) ? trim($this->name_en) : $this->name_en;
        $nameAr = is_string($this->name_ar ?? null) ? trim($this->name_ar) : $this->name_ar;

        $descEn = is_string($this->description_en ?? null) ? trim($this->description_en) : $this->description_en;
        $descAr = is_string($this->description_ar ?? null) ? trim($this->description_ar) : $this->description_ar;

        $this->merge([
            'name_en'         => $nameEn,
            'name_ar'         => $nameAr,
            'description_en'  => $descEn,
            'description_ar'  => $descAr,
        ]);
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return trans('products.validation');
    }

    public function attributes(): array
    {
        return trans('products.attributes');
    }
}
