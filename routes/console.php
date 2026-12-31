<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('ig-dm:process')->everyMinute()->withoutOverlapping();
Schedule::command('ig-scroll-like:process')->everyMinute()->withoutOverlapping();
Schedule::command('ig-growth:process')->everyMinute()->withoutOverlapping();
Schedule::command('ig-sessions:check-health')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('posts:process-recurring')->everyMinute()->withoutOverlapping();
Schedule::command('ig-statistics:snapshot')->everySixHours()->withoutOverlapping();
