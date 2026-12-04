<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled tasks: run by one cron job calling "php artisan schedule:run" every 15 minutes (see README, Deployment).
| Times are Montreal time and fall on a quarter hour, so a 15-minute cron always reaches them.
*/

// Analytics: summarize each finished month, then delete its detailed rows (catches up on missed days by itself)
Schedule::command('analytics:close-month')
    ->dailyAt('00:30')
    ->timezone('America/Toronto')
    ->withoutOverlapping();

// Analytics: latest MaxMind GeoLite2 City and ASN databases (MaxMind publishes on Tuesdays and Fridays)
Schedule::command('analytics:update-geoip')
    ->weeklyOn(3, '03:00') // Wednesdays
    ->timezone('America/Toronto')
    ->withoutOverlapping();
