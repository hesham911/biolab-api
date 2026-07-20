<?php

namespace App\Http\Requests\V1\MobileApps\Engineers\Tickets;

use App\Enum\SignatureRoleEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
     * Whether this request carries the combined customer + engineer payload.
     *
     * Detection is based on the presence of any combined-mode key rather than
     * all of them, so a partially filled combined payload still validates as
     * combined and reports the missing halves instead of silently falling back
     * to legacy mode.
     */
    public function isCombined(): bool
    {
        foreach (['customer_name', 'customer_signature', 'engineer_name', 'engineer_signature'] as $key) {
            if ($this->hasFile($key) || $this->filled($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Two payload shapes are accepted:
     *
     *  - Combined (the mobile flow): both signatures in one request. Roles are
     *    implicit in the field names, so `signed_by_role` is prohibited.
     *  - Legacy single: `name` + `signature` with an optional `signed_by_role`
     *    defaulting to CUSTOMER, kept so existing mobile builds keep working.
     *
     * Rating is customer feedback in both shapes and never applies to the
     * engineer signature.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $signatureFile = 'file|mimes:jpeg,png,jpg,gif|max:5120'; // 5MB max

        if ($this->isCombined()) {
            // Each signer is a name + file pair. Either half of a pair may be
            // omitted (that role simply isn't signing), but supplying one half
            // requires the other. "At least one complete pair" is enforced in
            // withValidator() below.
            return [
                'customer_name' => 'nullable|required_with:customer_signature|string|max:255',
                'customer_signature' => 'nullable|required_with:customer_name|'.$signatureFile,
                'engineer_name' => 'nullable|required_with:engineer_signature|string|max:255',
                'engineer_signature' => 'nullable|required_with:engineer_name|'.$signatureFile,
                'rating' => 'nullable|integer|min:1|max:5',
                'rating_note' => 'nullable|string|max:1000',
                // Legacy single-signature keys are ambiguous alongside the
                // combined payload, so reject rather than silently ignore them.
                'name' => 'prohibited',
                'signature' => 'prohibited',
                'signed_by_role' => 'prohibited',
            ];
        }

        return [
            'name' => 'required|string|max:255',
            'signature' => 'required|'.$signatureFile,
            'signed_by_role' => ['nullable', 'string', Rule::in([
                SignatureRoleEnum::CUSTOMER->value,
                SignatureRoleEnum::ENGINEER->value,
            ])],
            'rating' => 'nullable|integer|min:1|max:5|prohibited_if:signed_by_role,'.SignatureRoleEnum::ENGINEER->value,
            'rating_note' => 'nullable|string|max:1000|prohibited_if:signed_by_role,'.SignatureRoleEnum::ENGINEER->value,
        ];
    }

    /**
     * Enforce, for the combined payload, that at least one complete signature
     * pair (name + file) was supplied. The per-field required_with rules already
     * reject a half-filled pair; this closes the "names/files for neither role"
     * gap with a clear, field-anchored message.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->isCombined()) {
                return;
            }

            $hasEngineerPair = $this->filled('engineer_name') && $this->hasFile('engineer_signature');
            $hasCustomerPair = $this->filled('customer_name') && $this->hasFile('customer_signature');

            if (! $hasEngineerPair && ! $hasCustomerPair) {
                $validator->errors()->add(
                    'signature',
                    __('tickets.validation.at_least_one_signature_pair')
                );
            }
        });
    }

    /**
     * The role a legacy single signature is recorded under, defaulting to
     * CUSTOMER when the client does not specify one.
     */
    public function signedByRole(): SignatureRoleEnum
    {
        return SignatureRoleEnum::tryFrom((string) $this->input('signed_by_role'))
            ?? SignatureRoleEnum::CUSTOMER;
    }

    /**
     * The combined payload as service input: the customer signature carries the
     * rating, the engineer signature never does.
     *
     * @return array<int, array{role: SignatureRoleEnum, name: string, file: \Illuminate\Http\UploadedFile, rating: ?int, rating_note: ?string}>
     */
    public function combinedSignatures(): array
    {
        $signatures = [
            [
                'role' => SignatureRoleEnum::CUSTOMER,
                'name' => $this->input('customer_name'),
                'file' => $this->file('customer_signature'),
                'rating' => $this->input('rating') !== null ? (int) $this->input('rating') : null,
                'rating_note' => $this->input('rating_note'),
            ],
            [
                'role' => SignatureRoleEnum::ENGINEER,
                'name' => $this->input('engineer_name'),
                'file' => $this->file('engineer_signature'),
                'rating' => null,
                'rating_note' => null,
            ],
        ];

        // The customer half is optional, so drop any role that arrived without
        // an uploaded image rather than recording a signature with no file.
        return array_values(array_filter(
            $signatures,
            fn (array $signature): bool => $signature['file'] !== null
        ));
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
            'name.prohibited' => 'Use customer_name and engineer_name with the combined payload.',
            'signature.required' => 'Please upload a signature image.',
            'signature.mimes' => 'Signature must be an image file (jpeg, png, jpg, gif).',
            'signature.max' => 'Signature image must not exceed 5MB.',
            'signature.prohibited' => 'Use customer_signature and engineer_signature with the combined payload.',
            'customer_name.required' => 'Please provide the customer name for the signature.',
            'customer_name.required_with' => __('tickets.validation.customer_name_required_with'),
            'customer_signature.required' => 'Please upload the customer signature image.',
            'customer_signature.required_with' => __('tickets.validation.customer_signature_required_with'),
            'customer_signature.mimes' => 'Customer signature must be an image file (jpeg, png, jpg, gif).',
            'customer_signature.max' => 'Customer signature image must not exceed 5MB.',
            'engineer_name.required' => 'Please provide the engineer name for the signature.',
            'engineer_name.required_with' => __('tickets.validation.engineer_name_required_with'),
            'engineer_signature.required' => 'Please upload the engineer signature image.',
            'engineer_signature.required_with' => __('tickets.validation.engineer_signature_required_with'),
            'engineer_signature.mimes' => 'Engineer signature must be an image file (jpeg, png, jpg, gif).',
            'engineer_signature.max' => 'Engineer signature image must not exceed 5MB.',
            'signed_by_role.in' => 'Signed by role must be either customer or engineer.',
            'signed_by_role.prohibited' => 'Roles are implied by the field names in the combined payload.',
            'rating.integer' => 'Rating must be a whole number.',
            'rating.min' => 'Rating must be at least 1 star.',
            'rating.max' => 'Rating cannot exceed 5 stars.',
            'rating.prohibited_if' => 'Rating is only accepted on the customer signature.',
            'rating_note.max' => 'Rating note must not exceed 1000 characters.',
            'rating_note.prohibited_if' => 'Rating note is only accepted on the customer signature.',
        ];
    }
}
