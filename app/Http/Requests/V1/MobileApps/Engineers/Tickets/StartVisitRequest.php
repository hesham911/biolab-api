<?php

namespace App\Http\Requests\V1\MobileApps\Engineers\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class StartVisitRequest extends FormRequest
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
            // No additional validation rules needed for starting a visit
        ];
    }
}