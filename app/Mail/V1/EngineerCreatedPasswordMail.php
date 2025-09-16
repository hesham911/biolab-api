<?php

namespace App\Mail\V1;

use App\Models\Customer;
use App\Models\Engineer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EngineerCreatedPasswordMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $theme = 'biolab';
    public function __construct(
        public Engineer $engineer,
        public string $password
    ) {}

    public function build(): self
    {
        return $this->subject(__('engineer.mail.subject') ?: 'Your engineer account details')
            ->markdown('emails.customer.created-password', [
                'customer' => $this->engineer,
                'password' => $this->password,
                'loginUrl' => config('app.engineer_mobile'),
            ]);
    }
}

