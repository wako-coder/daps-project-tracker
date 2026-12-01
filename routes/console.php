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
