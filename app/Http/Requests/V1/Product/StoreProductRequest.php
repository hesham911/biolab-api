<?php

namespace App\Http\Requests\V1\Product;

use App\Rules\StrictImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name_en'   => ['required', 'string', 'max:255', 'regex:/^[A-Za-z ]+$/'],
            'name_ar'   => ['required', 'string', 'max:255'],

            'description_en'   => ['required', 'string',  'regex:/^[A-Za-z ]+$/'],
            'description_ar'   => ['required', 'string'],

            'image'      => ['required', new StrictImage()],
        ];
    }
}
