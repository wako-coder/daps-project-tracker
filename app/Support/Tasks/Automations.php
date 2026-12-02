<?php

namespace App\Support\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Automation;
use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifications\Notifier;

/**
 * Runs a project's automations: "when a task does X, do Y to it".
 *
 * The task model calls run() after a task is created or changed. A change made
 * by a rule does not set off other rules (no chains, so no loops), and is
 * credited to the rule in the audit log.
 */
class Automations
{
    /** Most rules a project can have. */
    public const LIMIT = 20;

    public const TRIGGERS = ['task_created', 'status_todo', 'status_in_progress', 'status_done', 'priority_high'];

    public const ACTIONS = ['assign', 'priority', 'status', 'label'];

    /** The rule being applied right now, if any. */
    private static ?Automation $running = null;

    public static function running(): ?Automation
    {
        return self::$running;
    }

    private static bool $paused = false;

    /** Run a bulk change (an import) without setting off rules. */
    public static function paused(callable $callback): mixed
    {
        $before = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $before;
        }
    }

    /** @return array<string, string> trigger => description */
    public static function triggerOptions(): array
    {
        return [
            'task_created' => __('a task is created'),
            'status_todo' => __('a task is moved to To do'),
            'status_in_progress' => __('a task is moved to In progress'),
            'status_done' => __('a task is marked done'),
            'priority_high' => __('a task is given high priority'),
        ];
    }

    /** The triggers a just-saved task has set off. @return list<string> */
    public static function triggersFor(Task $task, bool $created): array
    {
        if ($created) {
            return ['task_created'];
        }

        $triggers = [];

        if ($task->wasChanged('status')) {
            $triggers[] = 'status_'.$task->status->value;
        }

        if ($task->wasChanged('priority') && $task->priority === TaskPriority::High) {
            $triggers[] = 'priority_high';
        }

        return $triggers;
    }

    /** Apply the project's active rules for what just happened to the task. */
    public static function run(Task $task, bool $created = false): void
    {
        if (self::$paused || self::$running !== null || ($triggers = self::triggersFor($task, $created)) === []) {
            return;
        }

        $rules = Automation::where('project_id', $task->project_id)->where('active', true)
            ->whereIn('trigger', $triggers)->orderBy('id')->get();

        if ($rules->isEmpty()) {
            return;
        }

        // A fresh copy: the caller's instance is still in the middle of its own save.
        $target = Task::find($task->getKey());

        foreach ($rules as $rule) {
            self::$running = $rule;

            try {
                if (self::apply($rule, $target)) {
                    $rule->forceFill(['runs' => $rule->runs + 1, 'last_run_at' => now()])->saveQuietly();
                }
            } finally {
                self::$running = null;
            }
        }
    }

    /** Apply one rule. Returns whether it changed anything. */
    private static function apply(Automation $rule, Task $task): bool
    {
        $value = $rule->action_value;

        switch ($rule->action) {
            case 'assign':
                $user = $task->organization->users()->whereKey((int) $value)->first();

                if ($user === null || $task->assignee_id === $user->getKey()) {
                    return false;
                }

                $task->update(['assignee_id' => $user->getKey()]);
                Notifier::taskAssigned($task, auth()->user());

                return true;

            case 'priority':
            case 'status':
                $enum = $rule->action === 'priority' ? TaskPriority::tryFrom($value) : TaskStatus::tryFrom($value);

                if ($enum === null || $task->{$rule->action} === $enum) {
                    return false;
                }

                $task->update([$rule->action => $enum]);

                return true;

            case 'label':
                $label = Label::find((int) $value);

                if ($label === null || $task->labels()->whereKey($label->getKey())->exists()) {
                    return false;
                }

                $before = $task->labels()->pluck('name')->all();
                $task->labels()->attach($label->getKey());
                Audit::record($task->organization_id, 'task.labels_changed', $task, [
                    'labels' => [implode(', ', $before) ?: null, implode(', ', [...$before, $label->name])],
                ], $task->auditLabel(), $task->project_id);

                return true;
        }

        return false;
    }

    /** The values a rule's action can take, for the form. @return array<string, array<string, string>> */
    public static function actionOptions(Project $project): array
    {
        $organization = $project->organization;

        return [
            'assign' => $organization->users()->orderBy('name')->pluck('users.name', 'users.id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all(),
            'priority' => collect(TaskPriority::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all(),
            'status' => collect(TaskStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all(),
            'label' => Label::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all(),
        ];
    }

    /** A rule as a sentence. */
    public static function describe(Automation $rule): string
    {
        $value = $rule->action_value;

        $then = match ($rule->action) {
            'assign' => __('assign it to :name', ['name' => User::find((int) $value)?->name ?? __('a removed member')]),
            'priority' => __('set its priority to :priority', ['priority' => TaskPriority::tryFrom($value)?->label() ?? $value]),
            'status' => __('move it to :status', ['status' => TaskStatus::tryFrom($value)?->label() ?? $value]),
            'label' => __('add the label :label', ['label' => Label::find((int) $value)?->name ?? __('(deleted label)')]),
            default => $rule->action,
        };

        return __('When :trigger, :action', ['trigger' => self::triggerOptions()[$rule->trigger] ?? $rule->trigger, 'action' => $then]);
    }
}
