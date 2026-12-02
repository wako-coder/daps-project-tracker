<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Recurring work. One cron entry runs `php artisan schedule:run` every minute
 * (or a container started with APP_ROLE=scheduler does the same).
 *
 * A scheduled task that touches tenant data must go through each organization
 * with Tenant::run(); nothing here runs with the tenant bypass.
 */
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

// 04:00 UTC is early morning in East Africa, ahead of the 08:00 digest there.
Schedule::command('notifications:due-reminders')->dailyAt('04:00');
// Hourly, because 08:00 comes at a different hour in each user's time zone.
Schedule::command('notifications:digest')->hourly();

// Repeating tasks, made a week before they are due.
Schedule::command('tasks:recur')->dailyAt('03:00');

// A safety net: approving an expense already checks its project's budget.
Schedule::command('budget:check-alerts')->dailyAt('03:30');
// Report files are kept for 24 hours.
Schedule::command('reports:prune-exports')->hourly();

// Trials and paid periods that have ended.
Schedule::command('billing:expire')->dailyAt('02:30');

// Organizations deleted more than 30 days ago are erased for good.
Schedule::command('organizations:purge')->dailyAt('01:30');
