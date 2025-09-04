<?php

namespace App\Http\Requests\V1\Admin;

use App\Rules\StrictImage;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreAdminRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'       => ['required', 'string', 'max:255'],
            'email'      => ['required', 'email:rfc,dns','unique:users'],
            'role'       => ['sometimes', 'exists:roles,name'],
            'image'      => ['required', new StrictImage()],
        ];
    }

    public function prepareForValidation(): void
    {

        $this->merge([
            'name'       => $this->name,
            'role'       => $this->role,
            'image'      => $this->image,
            'email'      => $this->email,
        ]);
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return trans('admins.validation');
    }

    public function attributes(): array
    {
        return trans('admins.attributes');
    }
}
