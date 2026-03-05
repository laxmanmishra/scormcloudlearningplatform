<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| SCORM Reporting Schedule
|--------------------------------------------------------------------------
|
| Runs every hour to fetch registration progress from SCORM Cloud,
| save a local CSV, and optionally push to Google Sheets / email.
|
| Required cron entry on the server:
|   * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
|
*/
Schedule::command('scorm:fetch-reports --export=csv,sheets,email')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/scorm-reports.log'));

