<?php

namespace App\Http\Requests\V1\SalesTickets\Mobile\Delivery;

use App\Enum\DeliveryFailureReasonEnum;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FailDeliveryRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(DeliveryFailureReasonEnum::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function failureReason(): DeliveryFailureReasonEnum
    {
        return DeliveryFailureReasonEnum::from($this->validated('reason'));
    }

    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }
}
