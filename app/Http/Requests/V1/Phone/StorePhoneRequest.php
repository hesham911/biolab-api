<?php

namespace App\Http\Requests\V1\Phone;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StorePhoneRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isArray = (bool) $this->input('is_array', false);

        $base = [
            'number'       => ['required', 'string', 'max:32'],
            'country_code' => ['nullable', 'string', 'max:5'],
            'type'         => ['nullable', 'in:'.implode(',', config('phones.types'))],
            'is_primary'   => ['nullable', 'boolean'],
        ];

        if ($isArray) {
            return [
                'is_array'          => ['boolean'],
                'phones'            => ['required','array','min:1'],
                'phones.*.number'       => $base['number'],
                'phones.*.country_code' => $base['country_code'],
                'phones.*.type'         => $base['type'],
                'phones.*.is_primary'   => $base['is_primary'],
            ];
        }

        return [
            'is_array'     => ['boolean'],
            'number'       => $base['number'],
            'country_code' => $base['country_code'],
            'type'         => $base['type'],
            'is_primary'   => $base['is_primary'],
        ];
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'is_array' => filter_var($this->is_array, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false,
        ]);
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return trans('phones.validation');
    }

    public function attributes(): array
    {
        return trans('phones.attributes');
    }

    public function validatedPhones(): array
    {
        $data = $this->validated();

        if ($this->is_array) {
            return $data['phones'];
        }

        return [[
            'number'       => $data['number'],
            'country_code' => $data['country_code'] ?? null,
            'type'         => $data['type'] ?? 'mobile',
            'is_primary'   => $data['is_primary'] ?? false,
        ]];
    }
}
