<?php

namespace App\Listeners\V1;

use App\Events\Api\Admin\AdminCreated;
use App\Mail\V1\AdminCreatedPasswordMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPasswordToCustomerCreated implements ShouldQueue
{
    use InteractsWithQueue;


    public function handle(AdminCreated $event): void
    {
        try {
            Mail::to($event->admin->email)
                ->queue(new AdminCreatedPasswordMail($event->admin, $event->password));
        }catch (\Throwable $e){
            report($e);
            Log::error('Email not sent form SendPasswordToCustomerCreated',['error'=> $e]);
        }

    }
}
