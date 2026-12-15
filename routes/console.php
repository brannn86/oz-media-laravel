<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| Production needs `php artisan schedule:run` every minute from cron (it
| stays up for the minute to run sub-minute tasks), or `schedule:work`.
|
*/

// Song on air from each station's Icecast stream.
Schedule::command('stations:sync-now-playing')
    ->everyFifteenSeconds()
    ->withoutOverlapping(1)
    ->onOneServer();

// YouTube live chat into the website chat (stays connected for most of the minute).
// In the background so it doesn't hold up the tasks after it.
Schedule::command('oz:youtube-sync')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->runInBackground()
    ->onOneServer();

// Which video a station's YouTube channel is live with, for live_stream?channel= links.
Schedule::command('oz:youtube-live')
    ->everyMinute()
    ->withoutOverlapping(1)
    ->onOneServer();

// Peak live listeners per station per day, for the admin dashboard.
Schedule::command('oz:sample-listeners')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Website listeners and viewers per minute (from the player pings), for Analytics.
Schedule::command('analytics:flush-audience')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Safety net for listening-heartbeat keys that lost their TTL.
Schedule::command('oz:prune-redis-keys')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Move old chat to the archive table and purge long-deleted messages (queued).
Schedule::command('oz:archive-chat')
    ->dailyAt('03:30')
    ->timezone('Asia/Jakarta')
    ->onOneServer();

// Per-visitor analytics past the retention stated on the privacy page.
Schedule::command('analytics:prune-visitors')
    ->dailyAt('03:45')
    ->timezone('Asia/Jakarta')
    ->onOneServer();

// Team dashboard: tell each PIC about content due tomorrow (queued emails).
Schedule::command('oz:content-deadlines')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->onOneServer();

// Team dashboard: Monday weekly report, monthly report start and 5th-working-day deadline (queued emails).
Schedule::command('oz:report-reminders')
    ->weekdays()
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->onOneServer();
