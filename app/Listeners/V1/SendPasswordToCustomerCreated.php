<?php

namespace App\Listeners\V1;

use App\Events\Api\Customer\CustomerCreate;
use App\Mail\V1\CustomerCreatedPasswordMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPasswordToCustomerCreated implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(CustomerCreate $event): void
    {
        try {
            Mail::to($event->customer->email)
                ->queue(new CustomerCreatedPasswordMail($event->customer, $event->password));
        }catch (\Throwable $e){
            report($e);
            Log::error('Email not sent form SendPasswordToCustomerCreated',['error'=> $e]);
        }

    }
}
