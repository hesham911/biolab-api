<?php

namespace App\Http\Requests\V1\Engineers;

use App\Rules\PhoneRule;
use App\Rules\ValidPhoneNumber;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEngineerRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => ['required', 'email', Rule::unique('employees', 'email')->whereNull('deleted_at')],
            'username' => ['required', 'string', Rule::unique('employees', 'username')->whereNull('deleted_at')],

            'phones' => ['nullable', 'array', 'min:1', new PhoneRule(true)],
            'phones.*.number' => ['required_with:manager.phones', 'string', 'max:32', new ValidPhoneNumber],
            'phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'phones.*.type' => ['nullable', 'in:'.implode(',', config('phones.types', ['mobile', 'landline']))],
            'phones.*.is_primary' => ['nullable', 'boolean'],

            'image' => ['nullable', 'image', 'max:5120'], // 5MB max
        ];
    }

    public function prepareForValidation(): void
    {

        $this->merge([
            'name' => $this->name,
            'email' => $this->email,
            'username' => $this->username,
            'phones' => $this->phones,
        ]);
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
