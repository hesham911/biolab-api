<?php

namespace App\Http\Requests\V1\Auth;

use App\Models\User;
use App\Rules\StrictImage;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }
    protected function currentUser()
    {
        $user = User::query()->where('email',$this->email)->first();
        if ($user){
            return $user;
        }
        return null;
    }
    public function rules(): array
    {

        return [
            'name'  => ['sometimes', 'string', 'max:255'],
            'username' => [
                'sometimes',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->currentUser()?->id),
            ],
            'email' => [
                'sometimes',
                'email',
                'max:255',
                Rule::unique('users', 'username')->ignore($this->currentUser()?->username),
            ],
            'image' => ['nullable', new StrictImage()],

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
            'name'  => $this->filled('name')  ? trim((string) $this->name)  : $this->name,
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->email)) : $this->email,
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
