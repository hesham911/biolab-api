<?php

namespace App\Http\Requests\V1\Organizations;

use App\Rules\PhoneRule;
use App\Rules\ValidPhoneNumber;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule; // ← جديد

class UpdateOrganizationRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $org = $this->route('organization');
        $ownerId = $org?->customers()->where('type', 'owner')->first()->employee()->value('id');

        return [
            // Organization
            'name_en' => ['sometimes', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'type_id' => ['sometimes', 'integer', 'exists:organization_types,id'],
            'is_active' => ['sometimes', 'boolean'],

            // Manager (owner)
            'manager' => ['sometimes', 'array'],
            'manager.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'manager.username' => [
                'sometimes', 'nullable', 'string', 'max:255',
                Rule::unique('employees', 'username')->ignore($ownerId)->whereNull('deleted_at'),
            ],
            'manager.email' => [
                'sometimes', 'nullable', 'email', 'max:255',
                Rule::unique('employees', 'email')->ignore($ownerId)->whereNull('deleted_at'),
            ],

            // #### Phones = استبدال كامل (بدون id/delete) ####
            'manager.phones' => ['sometimes', 'array', new PhoneRule(false)],
            'manager.phones.*.number' => ['required', 'string', 'max:32', new ValidPhoneNumber],
            'manager.phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'manager.phones.*.type' => ['nullable', 'in:'.implode(',', config('phones.types', ['mobile', 'landline']))],
            'manager.phones.*.is_primary' => ['nullable', 'boolean'],
            // لو عندك is_active على الهاتف وعايز تدعمه، سيبه:
            'manager.phones.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // بما إننا في وضع "استبدال كامل" للهواتف:
            // كل عنصر لازم يكون له number (القواعد فوق بتفرض required بالفعل)
            foreach ((data_get($this->all(), 'manager.phones', []) ?: []) as $i => $p) {
                if (! filled($p['number'] ?? null)) {
                    $validator->errors()->add("manager.phones.$i.number", trans('phones.validation.number_required'));
                }
            }
        });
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
        return trans('organizations.validation');
    }

    public function attributes(): array
    {
        return trans('organizations.attributes');
    }
}
