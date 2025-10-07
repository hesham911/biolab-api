<?php

namespace App\Http\Requests\V1\Dashboard\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class AssignTicketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(['super_admin', 'branch_admin']);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => 'required|exists:branches,id',
            'engineer_id' => 'required|exists:engineers,id',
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
            'branch_id.required' => 'Please select a branch to assign the ticket to.',
            'branch_id.exists' => 'The selected branch is invalid.',
            'engineer_id.required' => 'Please select an engineer to assign the ticket to.',
            'engineer_id.exists' => 'The selected engineer is invalid.',
        ];
    }
}