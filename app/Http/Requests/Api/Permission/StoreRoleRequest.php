<?php

namespace App\Http\Requests\Api\Permission;

use App\Enum\PermissionTypesEnum;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreRoleRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slug_en'     => 'required|string|regex:/^[A-Za-z ]+$/|max:255',
            'slug_ar'     => 'required|string|max:240',
            'permissions' => 'required|array',
            'permissions.*'=> 'required|exists:permissions,name',
            'name'        => 'sometimes|string',
            'type'        => 'sometimes|string',
            'is_general'  => 'sometimes|boolean',
        ];
    }

    public function prepareForValidation(): void
    {
        $isGeneral = $this->input('is_general', 0); // ⬅️ استخدم is_general بدل isGeneral
        $type      = $this->input('type', PermissionTypesEnum::ALL->value);

        // حماية لو slug_en فاضي
        $slugEn = (string) $this->input('slug_en', '');
        $name   = $this->generateRoleName($slugEn);

        $this->merge([
            'name'        => $name,
            'type'        => $type,
            'is_general'  => $isGeneral,
            'slug_en'     => $slugEn,
            'slug_ar'     => $this->input('slug_ar'),
            'permissions' => $this->input('permissions', []),
        ]);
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

    public function generateRoleName($slug): string
    {
        return Str::slug($slug ?? '', '-');
    }
}
