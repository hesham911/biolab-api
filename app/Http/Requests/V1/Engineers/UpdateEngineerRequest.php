<?php

namespace App\Http\Requests\V1\Engineers;

use App\Models\Engineer;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEngineerRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    protected function engineerId(): ?int
    {
        $engineer = $this->route('engineer');
        if ($engineer instanceof Engineer) {
            return $engineer->employee?->id;
        }

        return is_numeric($engineer) ? (int) $engineer : null;
    }

    public function rules(): array
    {
        $id = $this->engineerId();

        return [
            'name' => ['sometimes', 'filled', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
                Rule::unique('employees', 'email')->ignore($id),
            ],
            'username' => [
                'sometimes',
                'nullable',
                'max:255',
                Rule::unique('employees', 'username')->ignore($id),
            ],
            // لو هتحدّث حالة التفعيل/الباسورد
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'filled', 'string', 'min:8'],

            // (اختياري) لو هتبعت الهواتف ضمن نفس الطلب
            'phones' => ['sometimes', 'array'],
            'phones.*.number' => ['required_with:phones', 'string', 'max:32'],
            'phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'phones.*.type' => ['nullable', 'in:'.implode(',', config('phones.types', []))],
            'phones.*.is_primary' => ['nullable', 'boolean'],

            'image' => ['nullable', 'image', 'max:5120'], // 5MB max
            'media_id' => ['nullable', 'integer', 'exists:media,id'],
        ];
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->filled('name') ? trim((string) $this->name) : $this->name,
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->email)) : $this->email,
            'username' => $this->filled('username') ? mb_strtolower(trim((string) $this->username)) : $this->username,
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
        return trans('engineers.validation');
    }

    public function attributes(): array
    {
        return trans('engineers.attributes');
    }
}
