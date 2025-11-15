<?php

namespace App\Http\Requests\V1\Branch;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name_en'           => ['sometimes', 'string', 'max:255'],
            'name_ar'           => ['sometimes', 'string', 'max:255'],

            'address_en'        => ['sometimes', 'string'],
            'address_ar'        => ['sometimes', 'string'],

            'latitude'          => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude'         => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],

            'country_id'        => ['sometimes', 'integer', 'exists:countries,id'],
            'state_id'          => ['nullable', 'integer', 'exists:states,id'],
            'organization_id'   => ['sometimes', 'integer', 'exists:organizations,id'],
            'city_id'           => ['nullable', 'integer', 'exists:cities,id'],

            // (اختياري) لو هتبعت الهواتف ضمن نفس الطلب
            'phones'                => ['sometimes', 'array'],
            'phones.*.number'       => ['required_with:phones', 'string', 'max:32'],
            'phones.*.country_code' => ['nullable', 'string', 'max:5'],
            'phones.*.type'         => ['nullable', 'in:' . implode(',', config('phones.types', []))],
            'phones.*.is_primary'   => ['nullable', 'boolean'],
            'biolab_branch_id'       => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('organization_id', config('branches.vendor_organization_id'))
                    ->where('is_active', true),
            ],
        ];
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'name_en'   => $this->filled('name_en') ? trim($this->name_en) : $this->name_en,
            'name_er'   => $this->filled('name_er') ? trim($this->name_er) : $this->name_er,
            'latitude'  => $this->filled('latitude') ? (float) $this->latitude : $this->latitude,
            'longitude' => $this->filled('longitude') ? (float) $this->longitude : $this->longitude,
            'biolab_branch_id' => $this->filled('biolab_branch_id') ? (int) $this->biolab_branch_id : null,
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
        return trans('branches.validation');
    }

    public function attributes(): array
    {
        return trans('branches.attributes');
    }
}
