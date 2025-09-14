<?php

namespace App\Mail\V1;

use App\Models\Customer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CustomerCreatedPasswordMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $theme = 'biolab';
    public function __construct(
        public Customer $customer,
        public string $password
    ) {}

    public function build(): self
    {
        return $this->subject(__('customers.mail.subject') ?: 'Your customer account details')
            ->markdown('emails.customer.created-password', [
                'customer' => $this->customer,
                'password' => $this->password,
                'loginUrl' => config('app.customer_mobile'),
            ]);
    }
}

