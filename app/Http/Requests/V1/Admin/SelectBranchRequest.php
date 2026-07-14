<?php

namespace App\Http\Requests\V1\Admin;

use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SelectBranchRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $branchRules = ['required', 'integer', 'exists:branches,id'];

        if ($admin = $this->user()) {
            $branchRules[] = Rule::in($admin->adminBranches()->pluck('branches.id')->toArray());
        }

        return [
            'branch_id' => $branchRules,
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return [
            'branch_id.required' => __('admins.validation.branch_id.required', [], app()->getLocale()),
            'branch_id.integer' => __('admins.validation.branch_id.integer', [], app()->getLocale()),
            'branch_id.exists' => __('admins.validation.branch_id.exists', [], app()->getLocale()),
            'branch_id.in' => __('admins.validation.branch_id.in', [], app()->getLocale()),
        ];
    }

    public function attributes(): array
    {
        return [
            'branch_id' => __('admins.attributes.branch_id', [], app()->getLocale()),
        ];
    }
}
