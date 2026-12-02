<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * The recurring jobs, in one list for both ways of running them:
 *
 *  - with a scheduler process (`php artisan schedule:work`, APP_ROLE=scheduler),
 *    routes/console.php gives each job its exact time; or
 *  - on a host without one (the free demo), something outside calls
 *    `php artisan schedule:due` (or the trigger URL) every hour, and each job
 *    runs when its time has passed and it has not run since.
 *
 * Times are UTC. Every job is safe to run twice; the record of the last run
 * (in the cache store, the database on the live site) keeps that rare.
 */
final class ScheduledJobs
{
    /** command => "hourly" or "daily HH:MM" */
    public const JOBS = [
        'organizations:purge' => 'daily 01:30',
        'billing:expire' => 'daily 02:30',
        'tasks:recur' => 'daily 03:00',
        'budget:check-alerts' => 'daily 03:30',
        // 04:00 UTC is early morning in East Africa, ahead of the 08:00 digest there.
        'notifications:due-reminders' => 'daily 04:00',
        'queue:prune-failed --hours=168' => 'daily 05:00',
        // Hourly, because 08:00 comes at a different hour in each user's time zone.
        'notifications:digest' => 'hourly',
        'reports:prune-exports' => 'hourly',
        'auth:clear-resets' => 'hourly',
    ];

    /** Run every job that is due and has not run since it became due. @return list<string> the commands run */
    public static function runDue(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $ran = [];

        // One run at a time, even if the trigger fires twice.
        Cache::lock('scheduled-jobs', 900)->get(function () use ($now, &$ran) {
            foreach (self::JOBS as $command => $when) {
                $dueSince = self::dueSince($when, $now);
                $key = 'scheduled-job:'.md5($command);
                $last = Cache::get($key);

                if ($dueSince === null || ($last !== null && $last >= $dueSince->getTimestamp())) {
                    continue;
                }

                rescue(fn () => Artisan::call($command), report: true);
                Cache::forever($key, $now->getTimestamp());
                $ran[] = $command;
            }
        });

        return $ran;
    }

    /** The latest moment the job became due, or null if it is not due yet today. */
    public static function dueSince(string $when, CarbonImmutable $now): ?CarbonImmutable
    {
        if ($when === 'hourly') {
            return $now->startOfHour();
        }

        [$hour, $minute] = array_map('intval', explode(':', substr($when, 6)));
        $today = $now->setTime($hour, $minute);

        return $now->gte($today) ? $today : null;
    }
}
