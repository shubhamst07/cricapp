<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule continuous background syncing of live cricket matches every 2 minutes
Schedule::command('cricket:sync-live')
    ->everyTwoMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Auto-Growth Agent: scan live/upcoming matches every 30m when GROWTH_AGENT_ENABLED=true
if (config('services.growth_agent.enabled')) {
    Schedule::command('growth:run --publish --limit=1')
        ->everyThirtyMinutes()
        ->withoutOverlapping(25)
        ->runInBackground();
}
