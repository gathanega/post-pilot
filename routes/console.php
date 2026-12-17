<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Every minute, claim scheduled posts that are due and queue their
 * deliveries. Run `php artisan schedule:work` locally or add the
 * `schedule:run` cron entry in production.
 */
Schedule::command('posts:dispatch')
    ->everyMinute()
    ->withoutOverlapping();
