<?php

namespace App\Console\Commands;

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Task;
use App\Support\Notifications\Notifier;
use App\Support\Tenant;
use Illuminate\Console\Command;

/**
 * Reminds assignees of open tasks that are due tomorrow or already overdue.
 * Works through one organization at a time, inside that organization's tenant
 * context. Safe to run twice in a day: a task is reminded about once per day.
 */
class SendDueReminders extends Command
{
    protected $signature = 'notifications:due-reminders';

    protected $description = 'Remind assignees of tasks that are due tomorrow or overdue';

    public function handle(): int
    {
        $sent = 0;

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$sent) {
            $sent += Tenant::run($organization, fn () => $this->remind($organization));
        });

        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }

    private function remind(Organization $organization): int
    {
        // "Tomorrow" as the organization's own calendar has it.
        $today = now($organization->timezone ?: config('app.timezone'))->startOfDay();
        $sent = 0;

        Task::query()
            ->with(['assignee', 'project', 'organization'])
            ->whereNotNull('assignee_id')
            ->where('status', '!=', TaskStatus::Done->value)
            ->where(fn ($due) => $due
                ->whereDate('due_date', $today->copy()->addDay()->toDateString())
                ->orWhereDate('due_date', '<', $today->toDateString()))
            ->whereHas('project', fn ($project) => $project->whereNull('archived_at'))
            ->chunkById(200, function ($tasks) use ($today, &$sent) {
                foreach ($tasks as $task) {
                    $sent += (int) Notifier::taskDue($task, $today);
                }
            });

        return $sent;
    }
}
