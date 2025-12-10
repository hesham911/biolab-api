<?php

namespace App\Http\Requests\V1\Admin;

use App\Rules\PhoneRule;
use App\Rules\StrictImage;
use App\Rules\ValidPhoneNumber;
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
        $typeValues = implode(',', array_map(fn ($case) => $case->value, \App\Enum\AdminTypesEnum::cases()));

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users'],
            'username' => ['required', 'string', 'unique:users,username'],
            'type' => ['required', 'string', 'in:'.$typeValues],
            'role' => ['sometimes', 'exists:roles,name'],
            'image' => ['nullable', new StrictImage],

            'branches' => [
                $this->input('type') === \App\Enum\AdminTypesEnum::BranchADMIN->value ? 'required' : 'nullable',
                'array',
                'min:1',
            ],
            'branches.*' => ['integer', 'exists:branches,id'],

            'phones' => ['nullable', 'array', 'min:1', new PhoneRule(true)],
            'phones.*.number' => ['required_with:manager.phones', 'string', 'max:32', new ValidPhoneNumber],
            'phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'phones.*.type' => ['nullable', 'in:'.implode(',', config('phones.types', ['mobile', 'landline']))],
            'phones.*.is_primary' => ['nullable', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        // Support both 'branches' and 'branch_ids' from frontend
        if ($this->has('branch_ids') && ! $this->has('branches')) {
            $this->merge(['branches' => $this->branch_ids]);
        }

        $this->merge([
            'name' => $this->name,
            'username' => $this->username,
            'type' => $this->type,
            'role' => $this->role,
            'image' => $this->image,
            'email' => $this->email,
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
