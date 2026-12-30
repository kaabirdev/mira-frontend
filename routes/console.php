<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Mira scheduled tasks
|--------------------------------------------------------------------------
|
| These entries back the "VPS / dedicated server" option. Add one crontab
| entry that runs `php artisan schedule:run` every minute and Laravel calls
| the tasks below. Shared hosting without a shell can instead hit the
| token-protected /cron/{token} URL once a day (see Admin -> Cron & tasks).
|
*/

Schedule::command('mira:run-task maintenance')->dailyAt('02:15')->withoutOverlapping();
Schedule::command('mira:run-task backup')->dailyAt('02:45')->withoutOverlapping();
Schedule::command('mira:run-task billing')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('mira:run-task cache')->weeklyOn(1, '03:15')->withoutOverlapping();
