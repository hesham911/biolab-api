<?php

namespace App\Http\Requests\V1\Dashboard\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class TransferTicketRequest extends FormRequest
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
            'to_branch_id' => 'required|exists:branches,id',
            'reason' => 'required|string|max:1000',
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
            'to_branch_id.required' => 'Please select a branch to transfer the ticket to.',
            'to_branch_id.exists' => 'The selected branch is invalid.',
            'reason.required' => 'Please provide a reason for the transfer.',
            'reason.max' => 'The reason must not exceed 1000 characters.',
        ];
    }
}