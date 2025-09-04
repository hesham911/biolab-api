<?php

namespace App\Http\Requests\Api\Permission;

use App\Trait\ApiResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;

class UpdateRoleRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slug_en'      => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z ]+$/', 'max:255'],
            'slug_ar'      => ['sometimes', 'required', 'string', 'max:240'],
            'permissions'  => ['sometimes', 'array'],
            'permissions.*'=> ['required_with:permissions', 'exists:permissions,name'],
            'type'         => ['sometimes'],
            'is_general'   => ['sometimes', 'boolean'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return trans('roles.validation');
    }

    public function attributes(): array
    {
        return trans('roles.attributes');
    }
}
