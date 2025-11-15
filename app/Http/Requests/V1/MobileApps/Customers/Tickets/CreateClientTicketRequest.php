<?php

namespace App\Http\Requests\V1\MobileApps\Customers\Tickets;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Models\Ticket;
use App\Trait\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator as LaravelValidator;

class CreateClientTicketRequest extends FormRequest
{
    use ApiResponse;

    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        return [
            'product_serial_id' => 'required|exists:product_serials,id',
            'alarm_code' => 'required|string|max:100',
            'alarm_message' => 'required|string|max:1000',
            'order_type' => 'sometimes|in:normal,urgent',
            'priority' => 'sometimes|in:normal,urgent',
            'attachments' => 'sometimes|array|max:5',
            'attachments.*' => 'file|mimes:jpeg,png,jpg,gif,pdf|max:10240', // 10MB max
        ];
    }

    public function withValidator(LaravelValidator $validator): void
    {
        $validator->after(function (LaravelValidator $v) {
            if (!$this->filled('product_serial_id')) {
                return;
            }

            $customer = $this->user()?->employable;
            if (!$customer) {
                return;
            }

            // Check if the equipment belongs to the customer's organization
            $serial = \App\Models\ProductSerial::find($this->input('product_serial_id'));
            if ($serial && $serial->organization_id !== $customer->organization_id) {
                $v->errors()->add('product_serial_id', 'You can only create tickets for equipment that belongs to your organization.');
                return;
            }

            $exists = Ticket::forCustomer($customer->id)
                ->where('product_serial_id', $this->input('product_serial_id'))
                ->byType(TicketTypeEnum::CLIENT_REQUEST)
                ->open()
                ->exists();

            if ($exists) {
                $v->errors()->add('product_serial_id', 'You already have an open ticket for this equipment.');
            }
        });
    }


    protected function failedValidation(Validator $validator)
    {
        return $this->validationApiResponse('validation fail', $validator->errors());
    }

    public function messages(): array
    {
        return [
            'product_serial_id.required' => 'Please select the equipment that needs maintenance.',
            'product_serial_id.exists' => 'The selected equipment is invalid.',
            'alarm_code.required' => 'Please provide the alarm code.',
            'alarm_message.required' => 'Please describe the issue or alarm message.',
            'attachments.max' => 'You can upload a maximum of 5 attachments.',
            'attachments.*.max' => 'Each attachment must not exceed 10MB.',
        ];
    }
//    public function messages(): array
//    {
//        return trans('branches.validation');
//    }
//    public function attributes(): array
//    {
//        return trans('branches.attributes');
//    }
}