<?php

namespace App\Http\Requests\V1\Customers;

use App\Models\Customer;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    protected function customerId(): ?int
    {
        // يدعم كلًا من binding ككائن أو كـ id
        $customer = $this->route('customer');
        if ($customer instanceof Customer) {
            return $customer->id;
        }
        return is_numeric($customer) ? (int) $customer : null;
    }

    public function rules(): array
    {
        $id = $this->customerId();

        return [
            'name'  => ['sometimes', 'filled', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'nullable',
                'email:rfc,dns',
                'max:255',
                Rule::unique('customers', 'email')->ignore($id),
            ],

            // لو هتحدّث حالة التفعيل/الباسورد
            'is_active' => ['sometimes', 'boolean'],
            'password'  => ['sometimes', 'filled', 'string', 'min:8'],

            // (اختياري) لو هتبعت الهواتف ضمن نفس الطلب
            'phones'                => ['sometimes', 'array'],
            'phones.*.number'       => ['required_with:phones', 'string', 'max:32'],
            'phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'phones.*.type'         => ['nullable', 'in:' . implode(',', config('phones.types', []))],
            'phones.*.is_primary'   => ['nullable', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'name'  => $this->filled('name')  ? trim((string) $this->name) : $this->name,
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->email)) : $this->email,
        ]);

        // دعم إدخال phone مفردة وتحويلها لمصفوفة
        if ($this->has('phone') && is_array($this->phone) && !$this->has('phones')) {
            $this->merge(['phones' => [$this->phone]]);
        }
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            $this->validationApiResponse('validation fail', $validator->errors())
        );
    }

    public function messages(): array
    {
        return trans('customers.validation');
    }

    public function attributes(): array
    {
        return trans('customers.attributes');
    }
}
