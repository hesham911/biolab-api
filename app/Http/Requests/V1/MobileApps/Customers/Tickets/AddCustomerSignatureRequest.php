<?php

namespace App\Http\Requests\V1\MobileApps\Customers\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class AddCustomerSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'signature' => 'required|file|mimes:jpeg,png,jpg,gif|max:5120',
            'rating' => 'required|integer|min:1|max:5',
            'rating_note' => 'nullable|string|max:1000',
        ];
    }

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


