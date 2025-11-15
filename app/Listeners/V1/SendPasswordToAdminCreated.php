<?php

namespace App\Listeners\V1;

use App\Events\Api\Admin\AdminCreated;
use App\Mail\V1\AdminCreatedPasswordMail;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPasswordToAdminCreated
{
    use InteractsWithQueue;


    public function handle(AdminCreated $event): void
    {
        try {
            Mail::to($event->admin->email)
                ->send(new AdminCreatedPasswordMail($event->admin, $event->password));
        }catch (\Throwable $e){
            report($e);
            Log::error('Email not sent form SendPasswordToAdminCreated',['error'=> $e]);
        }

    }
}
