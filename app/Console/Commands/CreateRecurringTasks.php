<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\TaskRecurrence;
use App\Support\Billing\PlanLimits;
use App\Support\Tasks\Recurrences;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Makes the next occurrences of repeating tasks, a week before they are due.
 * One organization at a time, in its own tenant context and calendar. Safe
 * to run more than once a day.
 */
class CreateRecurringTasks extends Command
{
    protected $signature = 'tasks:recur';

    protected $description = 'Create the coming occurrences of repeating tasks';

    public function handle(): int
    {
        $made = 0;

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$made) {
            if (! PlanLimits::for($organization)->allows('recurring')) {
                return;
            }

            $made += Tenant::run($organization, function () use ($organization) {
                $today = CarbonImmutable::now($organization->timezone ?: config('app.timezone'))->startOfDay();
                $count = 0;

                TaskRecurrence::with('task.project', 'task.organization')
                    ->where('active', true)
                    ->whereDate('next_due_on', '<=', $today->addDays(Recurrences::LEAD_DAYS)->toDateString())
                    ->whereHas('task.project', fn ($project) => $project->whereNull('archived_at'))
                    ->each(function (TaskRecurrence $recurrence) use ($today, &$count) {
                        $count += Recurrences::catchUp($recurrence, $today);
                    });

                return $count;
            });
        });

        $this->info("Created {$made} tasks.");

        return self::SUCCESS;
    }
}
