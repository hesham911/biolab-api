<?php

namespace App\Listeners\V1;

use App\Events\Api\Customer\CustomerCreate;
use App\Events\Api\Engineer\EngineerCreate;
use App\Mail\V1\CustomerCreatedPasswordMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPasswordToEngineerCreated implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(EngineerCreate $event): void
    {
        try {
            Mail::to($event->engineer->email)
                ->queue(new CustomerCreatedPasswordMail($event->engineer, $event->password));
        }catch (\Throwable $e){
            report($e);
            Log::error('Email not sent form SendPasswordToEngineerCreated',['error'=> $e]);
        }

    }
}
