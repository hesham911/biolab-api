<?php

namespace App\Http\Requests\V1\Branch;

use App\Rules\PhoneRule;
use App\Rules\StrictImage;
use App\Rules\ValidPhoneNumber;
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
            'name_en'                => ['required', 'string', 'max:255', 'regex:/^[A-Za-z ]+$/'],
            'name_ar'                => ['required', 'string', 'max:255'],

            'address_en'             => ['required', 'string', 'regex:/^[A-Za-z ]+$/'],
            'address_ar'             => ['required', 'string'],

            'latitude'               => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude'              => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],

            'city_id'                => ['nullable', 'integer', 'exists:cities,id'],
            'image'                  => ['nullable', new StrictImage()],
            'phones'                 => ['nullable','array','min:1', new PhoneRule(true)],
            'phones.*.number'        => ['required_with:manager.phones','string','max:32', new ValidPhoneNumber()],
            'phones.*.country_code'  => ['nullable','string','max:5'],
            'phones.*.type'          => ['nullable','in:'.implode(',', config('phones.types', ['mobile','landline']))],
            'phones.*.is_primary'    => ['nullable','boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        $nameEn = is_string($this->name_en ?? null) ? trim($this->name_en) : $this->name_en;
        $nameEr = is_string($this->name_ar ?? null) ? trim($this->name_ar) : $this->name_ar;

        $lat = $this->latitude !== null && $this->latitude !== '' ? (float) $this->latitude : null;
        $lng = $this->longitude !== null && $this->longitude !== '' ? (float) $this->longitude : null;

        $this->merge([
            'name_en'           => $nameEn,
            'name_ar'           => $nameEr,
            'latitude'          => $lat,
            'longitude'         => $lng,
            'city_id'           => $this->city_id,
            'organization_id'   => $this->organization_id,
            'address_ar'        => $this->address_ar,
            'address_en'        => $this->address_en,
            'phones'            => $this->phones,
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
