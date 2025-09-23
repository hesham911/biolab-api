<?php

namespace App\Http\Requests\V1\Organizations;

use App\Rules\StrictImage;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Arr;
use App\Rules\PhoneRule;
use App\Rules\ValidPhoneNumber;

class StoreOrganizationRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Organization
            'name_en'   => ['required', 'string', 'max:255', 'regex:/^[A-Za-z ]+$/'],
            'name_ar'   => ['required', 'string', 'max:255'],
            'type_id'   => [
                'required', 'integer',
                Rule::exists('organization_types', 'id')
                    ->where(fn($q) => $q->where('is_active', 1)),
            ],
            'is_active' => ['nullable', 'boolean'],

            // Branches
            'branches'               => ['required','array','min:1'],
            'branches.*.name_en'     => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'branches.*.name_ar'     => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'branches.*.address_en'  => ['nullable', 'string'],
            'branches.*.address_ar'  => ['nullable', 'string'],
            'branches.*.latitude'    => ['nullable', 'numeric', 'between:-90,90'],
            'branches.*.longitude'   => ['nullable', 'numeric', 'between:-180,180'],
            'branches.*.city_id'     => ['required', 'integer', 'exists:cities,id'],
            'branches.*.is_active'   => ['nullable', 'boolean'],

            // Manager (اختياري)
            'manager'                    => ['nullable','array'],
            'manager.name'               => ['nullable','string','max:255'],
            'manager.email'             => [
                'nullable','email:rfc,dns','max:255',
                Rule::unique('customers','email')->whereNull('deleted_at'), // يمنع التكرار قبل الـ DB
            ],

            // Phones (اختياري) — Rule classes
            'manager.phones'                 => ['nullable','array','min:1', new PhoneRule(true)],
            'manager.phones.*.number'        => ['required_with:manager.phones','string','max:32', new ValidPhoneNumber()],
            'manager.phones.*.country_code'  => ['nullable','string','max:5'],
            'manager.phones.*.type'          => ['nullable','in:'.implode(',', config('phones.types', ['mobile','landline']))],
            'manager.phones.*.is_primary'    => ['nullable','boolean'],
            'image'                          => ['nullable', new StrictImage()],
        ];
    }

    public function prepareForValidation(): void
    {
        $nameEn = is_string($this->name_en ?? null) ? trim($this->name_en) : $this->name_en;
        $nameAr = is_string($this->name_ar ?? null) ? trim($this->name_ar) : $this->name_ar;

        // branches: JSON -> array
        $branches = $this->input('branches');
        if (is_string($branches)) {
            $decoded = json_decode($branches, true);
            if (json_last_error() === JSON_ERROR_NONE) $branches = $decoded;
        }
        if (!is_array($branches)) $branches = [];
        $branches = array_map(function ($b) {
            $b = is_array($b) ? $b : [];
            return [
                'name_en'    => isset($b['name_en']) ? trim((string)$b['name_en']) : null,
                'name_ar'    => isset($b['name_ar']) ? trim((string)$b['name_ar']) : null,
                'address_en' => isset($b['address_en']) ? trim((string)$b['address_en']) : null,
                'address_ar' => isset($b['address_ar']) ? trim((string)$b['address_ar']) : null,
                'latitude'   => isset($b['latitude']) ? (float)$b['latitude'] : null,
                'longitude'  => isset($b['longitude']) ? (float)$b['longitude'] : null,
                'city_id'    => isset($b['city_id']) ? (int)$b['city_id'] : null,
                'is_active'  => array_key_exists('is_active',$b) ? (bool)$b['is_active'] : true,
            ];
        }, $branches);

        // manager: JSON -> array
        $manager = $this->input('manager');
        if (is_string($manager)) {
            $decoded = json_decode($manager, true);
            if (json_last_error() === JSON_ERROR_NONE) $manager = $decoded;
        }
        if (!is_array($manager)) $manager = [];

        // phones normalize
        $phones = Arr::get($manager, 'phones', []);
        if (!is_array($phones)) $phones = [];
        $phones = array_map(function ($p) {
            $p = is_array($p) ? $p : [];
            return [
                'number'       => isset($p['number']) ? trim((string)$p['number']) : null,
                'country_code' => isset($p['country_code']) ? trim((string)$p['country_code']) : null,
                'type'         => $p['type'] ?? null,
                'is_primary'   => array_key_exists('is_primary',$p) ? (bool)$p['is_primary'] : false,
                'is_active'    => array_key_exists('is_active',$p)  ? (bool)$p['is_active']  : true,
            ];
        }, $phones);
        $manager['phones'] = $phones;

        $this->merge([
            'name_en'   => $nameEn,
            'name_ar'   => $nameAr,
            'type_id'   => $this->type_id,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'branches'  => $branches,
            'manager'   => $manager,
            'image'     => $this->image,
        ]);
    }

    public function withValidator($validator)
    {
        $validator->after(function($v){
            // تلازم الإحداثيات
            foreach (($this->input('branches') ?? []) as $i => $b) {
                $latSet = filled($b['latitude'] ?? null);
                $lngSet = filled($b['longitude'] ?? null);
                if ($latSet xor $lngSet) {
                    $msg = __('organizations.validation.lat_lng_pair_required');
                    $v->errors()->add("branches.$i.latitude",  $msg);
                    $v->errors()->add("branches.$i.longitude", $msg);
                }
            }

            // لو manager اتلمس ⇒ نطلب الاسم والإيميل
            $mgr    = $this->input('manager', []);
            $phones = $mgr['phones'] ?? [];
            $touched = filled($mgr['name'] ?? null) || filled($mgr['email'] ?? null) || !empty($phones);

            if ($touched) {
                if (blank($mgr['name'] ?? null)) {
                    $v->errors()->add('manager.name', __('organizations.validation.manager_name_required'));
                }
                if (blank($mgr['email'] ?? null)) {
                    $v->errors()->add('manager.email', __('organizations.validation.manager_email_required'));
                }
            }
        });
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return array_merge(trans('organizations.validation'), [
            'branches.*.city_id.required' => __('organizations.validation.city_required'),
            'branches.*.city_id.exists'   => __('organizations.validation.city_not_found'),
        ]);
    }

    public function attributes(): array
    {
        return trans('organizations.attributes');
    }
}
