<?php

namespace App\Http\Requests\V1\MobileApps\Engineers\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class AddSignatureRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('engineer');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => 'required|in:engineer,instrument_user',
            'name' => 'required|string|max:255',
            'signature' => 'required|file|mimes:jpeg,png,jpg,gif|max:5120', // 5MB max
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Please specify the signature role.',
            'role.in' => 'Signature role must be either engineer or instrument_user.',
            'name.required' => 'Please provide the signer\'s name.',
            'signature.required' => 'Please upload a signature image.',
            'signature.mimes' => 'Signature must be an image file (jpeg, png, jpg, gif).',
            'signature.max' => 'Signature image must not exceed 5MB.',
        ];
    }
}