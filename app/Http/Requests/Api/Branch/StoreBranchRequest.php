<?php

namespace App\Http\Requests\Api\Branch;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreBranchRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name_en'   => ['required', 'string', 'max:255', 'regex:/^[A-Za-z ]+$/'],
            'name_er'   => ['required', 'string', 'max:255'],

            'latitude'  => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],

            'country_id' => ['sometimes', 'integer', 'exists:countries,id'],
            'state_id'   => ['nullable', 'integer', 'exists:states,id'],
            'city_id'    => ['nullable', 'integer', 'exists:cities,id'],
        ];
    }

    public function prepareForValidation(): void
    {
        $countryId = $this->input('country_id', 248);

        $nameEn = is_string($this->name_en ?? null) ? trim($this->name_en) : $this->name_en;
        $nameEr = is_string($this->name_er ?? null) ? trim($this->name_er) : $this->name_er;

        $lat = $this->latitude !== null && $this->latitude !== '' ? (float) $this->latitude : null;
        $lng = $this->longitude !== null && $this->longitude !== '' ? (float) $this->longitude : null;

        $this->merge([
            'name_en'    => $nameEn,
            'name_er'    => $nameEr,
            'latitude'   => $lat,
            'longitude'  => $lng,
            'country_id' => $countryId,
            'state_id'   => $this->state_id,
            'city_id'    => $this->city_id,
        ]);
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
