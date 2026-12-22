<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Daily cleanup of records nothing can use any more. Production needs Laravel's scheduler running.
 * Each time is its own, so a slow cleanup does not hold up the next.
 */
Schedule::command('passport:purge')->dailyAt('03:00')->onOneServer();
Schedule::command('auth:clear-resets')->dailyAt('03:10')->onOneServer();
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:20')->onOneServer();
Schedule::command('model:prune')->dailyAt('03:30')->onOneServer();
