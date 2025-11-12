<?php

namespace App\Http\Requests\V1\Customers\Mobile;

use App\Models\Customer;
use App\Trait\ApiResponse;
use Illuminate\Support\Facades\Auth;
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

    public function rules(): array
    {

        return [
            'owner.name'      => ['sometimes', 'string', 'max:255'],
            'owner.username'  => ['sometimes', 'string', 'max:255',
                Rule::unique('employees', 'username')->ignore(Auth::id()),
            ],
            'owner.email'     => ['sometimes', 'nullable', 'email:rfc,dns', 'max:255',
                Rule::unique('employees', 'email')->ignore(Auth::id()),
            ],
            'owner.password'  => ['sometimes','string', 'min:8'],

            'owner.phones'                => ['sometimes', 'array'],
            'owner.phones.*.number'       => ['required_with:phones', 'string', 'max:32'],
            'owner.phones.*.country_code' => ['sometimes', 'string', 'max:5'],
            'owner.phones.*.type'         => ['sometimes', 'in:' . implode(',', config('phones.types', []))],
            'owner.phones.*.is_primary'   => ['sometimes', 'boolean'],

            'organization.name_en'  => ['sometimes', 'string', 'max:255'],
            'organization.website'  => ['sometimes', 'string', 'max:255'],
            'organization.name_ar'  => ['sometimes', 'string', 'max:255'],
            'organization.type_id'  => ['sometimes', 'integer',
                Rule::exists('organization_types', 'id')
                    ->where(fn($q)  => $q->where('is_active', 1)),
            ],
            'branches.latitude'     => ['sometimes'],
            'branches.longitude'    => ['sometimes'],
            'branches.id'           => ['sometimes','nullable', Rule::exists('branches', 'id')],
            'customers.*.id'        => ['nullable', 'integer'],
            'customers.*.name'      => ['sometimes', 'string', 'max:255'],
            'customers.*.username'  => ['sometimes', 'string', 'max:255'], //TODO:- add validation for username unique
            'customers.*.password'  => ['sometimes','string', 'min:8'],
            'customers.*.phones'    => ['sometimes', 'array'],
            'customers.*.phones.*.number'  => ['required_with:phones', 'string', 'max:32'],
            'customers.*.phones.*.country_code' => ['sometimes', 'string', 'max:5'],
            'customers.*.phones.*.type'  => ['sometimes', 'in:' . implode(',', config('phones.types', []))],
            'customers.*.phones.*.is_primary'  => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $customers = $this->input('customers', []);
        if (!is_array($customers)) {
            return;
        }

        $dynamic = [];

        foreach ($customers as $i => $row) {
            $id = data_get($row, 'id');

            $uniqueEmail = Rule::unique('employees', 'email');
            if ($id) {
                $uniqueEmail->ignore($id);
            }

            $dynamic["customers.$i.email"] = [
                'sometimes', 'nullable', 'email:rfc,dns', 'max:255', $uniqueEmail,
            ];
        }

        if ($dynamic) {
            $validator->addRules($dynamic);
        }
    }



    public function prepareForValidation(): void
    {
        $this->merge([
            'name'  => $this->filled('name')  ? trim((string) $this->name) : $this->name,
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->email)) : $this->email,
        ]);

        if ($this->has('phone') && is_array($this->phone) && !$this->has('phones')) {
            $this->merge(['phones' => [$this->phone]]);
        }
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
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
