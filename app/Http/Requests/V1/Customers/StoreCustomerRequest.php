<?php

namespace App\Http\Requests\V1\Customers;

use App\Rules\PhoneRule;
use App\Rules\StrictImage;
use App\Rules\ValidPhoneNumber;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'                   => [
                'required',
                'string',
                'max:255',
                Rule::unique('customers','email')->whereNull('deleted_at'),
                ],
            'email'                  => ['required', 'email:rfc,dns','unique:users'],
            'phones'                 => ['nullable','array','min:1', new PhoneRule(true)],
            'phones.*.number'        => ['required_with:manager.phones','string','max:32', new ValidPhoneNumber()],
            'phones.*.country_code'  => ['nullable','string','max:5'],
            'phones.*.type'          => ['nullable','in:'.implode(',', config('phones.types', ['mobile','landline']))],
            'phones.*.is_primary'    => ['nullable','boolean'],
        ];
    }

    public function prepareForValidation(): void
    {

        $this->merge([
            'name'        => $this->name,
            'email'       => $this->email,
            'phones'      => $this->phones,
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
