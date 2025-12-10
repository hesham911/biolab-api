<?php

namespace App\Http\Requests\V1\Admin;

use App\Models\User;
use App\Rules\StrictImage;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    protected function currentUserId(): ?int
    {
        $user = User::query()->where('email', $this->email)->first();
        if ($user) {
            return $user->id;
        }

        return null;
    }

    public function rules(): array
    {
        $typeValues = implode(',', array_map(fn ($case) => $case->value, \App\Enum\AdminTypesEnum::cases()));

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->currentUserId()),
            ],
            'username' => [
                'sometimes',
                'string',
                Rule::unique('users', 'username')->ignore($this->currentUserId()),
            ],
            'type' => ['sometimes', 'string', 'in:'.$typeValues],
            'role' => ['sometimes', 'exists:roles,name'],
            'image' => ['sometimes', new StrictImage],

            'branches' => [
                $this->input('type') === \App\Enum\AdminTypesEnum::BranchADMIN->value ? 'sometimes' : 'nullable',
                'array',
                'min:1',
            ],
            'branches.*' => ['integer', 'exists:branches,id'],

            // (اختياري) لو هتبعت الهواتف ضمن نفس الطلب
            'phones' => ['sometimes', 'array'],
            'phones.*.number' => ['required_with:phones', 'string', 'max:32'],
            'phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'phones.*.type' => ['nullable', 'in:'.implode(',', config('phones.types', []))],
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
            'name' => $this->filled('name') ? trim((string) $this->name) : $this->name,
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->email)) : $this->email,
            'role' => $this->filled('role') ? trim((string) $this->role) : $this->role,
            // image تُترك كما هي
        ]);

        // دعم إدخال phone مفردة وتحويلها لمصفوفة
        if ($this->has('phone') && is_array($this->phone) && ! $this->has('phones')) {
            $this->merge(['phones' => [$this->phone]]);
        }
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
