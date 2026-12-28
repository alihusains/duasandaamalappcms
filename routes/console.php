<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep the Majmuo mirror, events and mapping fresh without touching approved
// local content. Changes land in the pending review queue only.
Schedule::command('majmuo:sync --events --map')
    ->hourly()
    ->withoutOverlapping();
