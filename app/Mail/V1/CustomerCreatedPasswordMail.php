<?php

namespace App\Mail\V1;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CustomerCreatedPasswordMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public object $admin,
        public string $password
    ) {}

    public function build(): self
    {
        return $this->subject(__('customer.mail.subject') ?: 'Your admin account')
            ->markdown('emails.customer.created-password', [
                'admin'    => $this->admin,
                'password' => $this->password,
                'loginUrl' => config('app.customer_mobile'),
            ]);
    }
}
