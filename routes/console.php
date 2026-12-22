<?php

use Illuminate\Support\Facades\Schedule;

// Schedule automated 3-day rent due alerts daily at 08:30 AM
Schedule::command('tenants:send-rent-reminders')
    ->dailyAt('08:30')
    ->withoutOverlapping()
    ->runInBackground();

// Schedule daily Cloud-ZIP backup to Gmail (Fatumaalibarakadobo@gmail.com) at 21:00
Schedule::command('backup:email')
    ->dailyAt('21:00')
    ->withoutOverlapping()
    ->runInBackground();
