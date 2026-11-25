<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs. On the server, one cron line runs the scheduler every minute (see DEPLOY.md):
|   * * * * * cd /var/www/warehouse && php artisan schedule:run >> /dev/null 2>&1
*/

// Daily backup of the database and receipt photos at 02:00 Baghdad time (spec section 10).
Schedule::command('warehouse:backup')
    ->dailyAt('02:00')
    ->timezone('Asia/Baghdad')
    ->withoutOverlapping();
