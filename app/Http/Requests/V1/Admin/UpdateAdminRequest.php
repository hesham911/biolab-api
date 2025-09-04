<?php

namespace App\Http\Requests\V1\Admin;

use App\Models\User;
use App\Rules\StrictImage;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }
    protected function currentUserId(): ?int
    {
      $user = User::query()->where('email',$this->email)->first();
        if ($user){
            return $user->id;
        }
        return null;
    }
    public function rules(): array
    {

        return [
            'name'  => ['sometimes', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'email:rfc,dns',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->currentUserId()),
            ],
            'role'  => ['sometimes', 'exists:roles,name'],
            'image' => ['sometimes', new StrictImage()],
        ];
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'name'  => $this->filled('name')  ? trim((string) $this->name)  : $this->name,
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->email)) : $this->email,
            'role'  => $this->filled('role')  ? trim((string) $this->role)  : $this->role,
            // image تُترك كما هي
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
