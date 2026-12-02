<?php

namespace App\Support\Tasks;

use App\Enums\TaskStatus;
use App\Models\CustomFieldValue;
use App\Models\Task;
use App\Models\TaskRecurrence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Makes the occurrences of repeating tasks.
 *
 * Each occurrence is a copy of the task the repeat was set on (title,
 * description, assignee, priority, cost, labels and field values), made a
 * week before it is due so people can see it coming. A task is made at most
 * once per repeat and due date (a unique index), so running twice is safe.
 */
class Recurrences
{
    /** How many days ahead an occurrence is made. */
    public const LEAD_DAYS = 7;

    /** Most occurrences made for one repeat in one run, so a long gap cannot flood a project. */
    private const PER_RUN = 31;

    /** Make every occurrence of the repeat that is due within the lead time. Returns how many were made. */
    public static function catchUp(TaskRecurrence $recurrence, CarbonImmutable $today): int
    {
        $pattern = $recurrence->task;

        if ($pattern === null || $pattern->due_date === null) {
            return 0;
        }

        $anchorDay = $pattern->due_date->day;
        // Calendar days compared as text: "today" is in the reader's time zone, stored dates are not.
        $horizon = $today->addDays(self::LEAD_DAYS)->toDateString();
        $made = 0;

        while ($recurrence->active && $recurrence->next_due_on->toDateString() <= $horizon && $made < self::PER_RUN) {
            $due = $recurrence->next_due_on;

            if ($recurrence->ends_on !== null && $due->gt($recurrence->ends_on)) {
                $recurrence->active = false;
                break;
            }

            $made += (int) self::occurrence($recurrence, $pattern, $due);
            $recurrence->next_due_on = $recurrence->after($due, $anchorDay);
        }

        if ($recurrence->ends_on !== null && $recurrence->next_due_on->gt($recurrence->ends_on)) {
            $recurrence->active = false;
        }

        $recurrence->saveQuietly();

        return $made;
    }

    /** Make the occurrence due on the date, unless it exists. */
    private static function occurrence(TaskRecurrence $recurrence, Task $pattern, CarbonImmutable $due): bool
    {
        if (Task::where('recurrence_id', $recurrence->id)->whereDate('due_date', $due->toDateString())->exists()) {
            return false;
        }

        return DB::transaction(function () use ($recurrence, $pattern, $due) {
            $length = $pattern->start_date ? (int) $pattern->start_date->diffInDays($pattern->due_date) : null;
            $isMember = $pattern->assignee_id !== null
                && $pattern->organization->users()->whereKey($pattern->assignee_id)->exists();

            $task = $pattern->project->tasks()->make([
                'title' => $pattern->title,
                'description' => $pattern->description,
                'priority' => $pattern->priority,
                'status' => TaskStatus::Todo,
                'estimated_cost_santim' => $pattern->estimated_cost_santim,
                'assignee_id' => $isMember ? $pattern->assignee_id : null,
                'milestone_id' => null,
                'start_date' => $length === null ? null : $due->subDays($length),
                'due_date' => $due,
            ]);
            $task->recurrence_id = $recurrence->id;
            $task->created_by = $recurrence->created_by;
            $task->save();

            $labels = $pattern->labels()->pluck('labels.id')->all();
            if ($labels !== []) {
                $task->labels()->attach($labels);
            }

            foreach (CustomFieldValue::where('task_id', $pattern->id)->get() as $value) {
                CustomFieldValue::create(['task_id' => $task->id, 'custom_field_id' => $value->custom_field_id, 'value' => $value->value]);
            }

            return true;
        });
    }
}
