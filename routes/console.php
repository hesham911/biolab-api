<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

//Artisan::command('queue:tick', function () {
//    $this->call('queue:work', [
//        '--once'    => true,
//        '--queue'   => 'default',
//        '--sleep'   => 3,
//        '--tries'   => 3,
//        '--timeout' => 90,
//    ]);
//})->purpose('Process the queue once and exit');
//
//Schedule::command('queue:tick')
//    ->everyMinute()
//    ->withoutOverlapping()
//    ->runInBackground();
//
//Schedule::command('queue:restart')->hourly();