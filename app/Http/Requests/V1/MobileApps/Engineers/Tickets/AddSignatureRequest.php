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
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'signature' => 'required|file|mimes:jpeg,png,jpg,gif|max:5120', // 5MB max
            'rating' => 'required|integer|min:1|max:5',
            'rating_note' => 'nullable|string|max:1000'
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
            'name.required' => 'Please provide the name for the signature.',
            'name.max' => 'Name must not exceed 255 characters.',
            'signature.required' => 'Please upload a signature image.',
            'signature.mimes' => 'Signature must be an image file (jpeg, png, jpg, gif).',
            'signature.max' => 'Signature image must not exceed 5MB.',
            'rating.required' => 'Please provide a rating (1-5 stars).',
            'rating.integer' => 'Rating must be a whole number.',
            'rating.min' => 'Rating must be at least 1 star.',
            'rating.max' => 'Rating cannot exceed 5 stars.',
            'rating_note.max' => 'Rating note must not exceed 1000 characters.',
        ];
    }
}