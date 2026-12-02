<?php

use App\Support\ScheduledJobs;
use Illuminate\Support\Facades\Schedule;

/*
 * Recurring work, listed once in App\Support\ScheduledJobs. With a scheduler
 * process (`php artisan schedule:work`, or a container with
 * APP_ROLE=scheduler) each job runs at its time from here. A host without
 * one calls `schedule:due` or the trigger URL every hour instead.
 *
 * A scheduled task that touches tenant data must go through each organization
 * with Tenant::run(); nothing here runs with the tenant bypass.
 */
foreach (ScheduledJobs::JOBS as $command => $when) {
    $event = Schedule::command($command);

    $when === 'hourly' ? $event->hourly() : $event->dailyAt(substr($when, 6));
}
