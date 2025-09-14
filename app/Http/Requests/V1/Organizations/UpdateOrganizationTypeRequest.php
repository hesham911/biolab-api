<?php

namespace App\Http\Requests\V1\Organizations;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrganizationTypeRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name_en'   => ['sometimes', 'string', 'max:255', 'regex:/^[A-Za-z ]+$/'],
            'name_ar'   => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'name_en' => $this->filled('name_en') ? trim($this->name_en) : $this->name_en,
            'name_ar' => $this->filled('name_ar') ? trim($this->name_ar) : $this->name_ar,
        ]);
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return trans('organization_types.validation');
    }

    public function attributes(): array
    {
        return trans('organization_types.attributes');
    }
}
