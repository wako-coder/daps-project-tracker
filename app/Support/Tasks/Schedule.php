<?php

namespace App\Support\Tasks;

use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A project's schedule: moving tasks (and what waits for them), the
 * critical path, and baselines.
 *
 * Dates are calendar days. A task with only one date lasts that one day.
 */
class Schedule
{
    /**
     * Give a task new dates. With $shiftDependents, the tasks that wait for it
     * (and those that wait for them) and would now start before their
     * prerequisite ends are moved later by the same number of days.
     *
     * @return list<Task> the other tasks that were moved
     */
    public static function move(Task $task, ?string $start, ?string $due, bool $shiftDependents): array
    {
        return DB::transaction(function () use ($task, $start, $due, $shiftDependents) {
            $oldEnd = self::end($task);
            $task->update(['start_date' => $start, 'due_date' => $due]);
            $newEnd = self::end($task->refresh());

            $moved = [];
            if ($shiftDependents && $oldEnd !== null && $newEnd !== null && $newEnd->gt($oldEnd)) {
                $days = (int) $oldEnd->diffInDays($newEnd);
                $queue = [$task];
                $seen = [$task->id => true];

                while ($queue !== []) {
                    $current = array_shift($queue);
                    $currentEnd = self::end($current);

                    foreach ($current->dependents()->get() as $dependent) {
                        $dependentStart = self::start($dependent);

                        if (isset($seen[$dependent->id]) || $dependentStart === null || $currentEnd === null || $dependentStart->gt($currentEnd)) {
                            continue;
                        }

                        $seen[$dependent->id] = true;
                        $dependent->update([
                            'start_date' => $dependent->start_date?->copy()->addDays($days),
                            'due_date' => $dependent->due_date?->copy()->addDays($days),
                        ]);
                        $moved[] = $dependent;
                        $queue[] = $dependent;
                    }
                }
            }

            return $moved;
        });
    }

    /** Tasks waiting for this one that would start on or before the given end. @return Collection<int, Task> */
    public static function clashes(Task $task, ?CarbonImmutable $end = null): Collection
    {
        $end ??= self::end($task);

        return $end === null ? collect() : $task->dependents()->get()
            ->filter(fn (Task $d) => ($s = self::start($d)) !== null && $s->lte($end))->values();
    }

    /**
     * Days each dated task can slip without moving the project's finish, from
     * the dependencies and the dates as planned. 0 (or less) is critical.
     *
     * @param  Collection<int, Task>  $tasks
     * @param  Collection<int, object{task_id: int, depends_on_id: int}>  $links
     * @return array<int, int> task id => days of slack
     */
    public static function slack(Collection $tasks, Collection $links): array
    {
        $dated = $tasks->filter(fn (Task $t) => self::end($t) !== null)->keyBy('id');
        if ($dated->isEmpty()) {
            return [];
        }

        $finish = $dated->map(fn (Task $t) => self::end($t))->max();
        $dependents = $links->groupBy('depends_on_id');

        // Latest day each task may end: the day before the earliest latest-start of what waits for it.
        $latestEnd = [];
        $visit = function (int $id) use (&$visit, &$latestEnd, $dated, $dependents, $finish): CarbonImmutable {
            if (isset($latestEnd[$id])) {
                return $latestEnd[$id];
            }
            $latestEnd[$id] = $finish; // guards against a loop in bad data

            $limit = $finish;
            foreach ($dependents->get($id, []) as $link) {
                $next = $dated->get($link->task_id);
                if ($next === null) {
                    continue;
                }
                $nextLatestStart = $visit($next->id)->subDays(self::length($next) - 1);
                $limit = $nextLatestStart->subDay()->lt($limit) ? $nextLatestStart->subDay() : $limit;
            }

            return $latestEnd[$id] = $limit;
        };

        $slack = [];
        foreach ($dated as $id => $task) {
            $slack[$id] = (int) self::end($task)->diffInDays($visit($id), false);
        }

        return $slack;
    }

    public static function saveBaseline(Project $project, string $name, ?User $by): ScheduleBaseline
    {
        $tasks = $project->tasks()->get(['id', 'start_date', 'due_date']);

        $baseline = new ScheduleBaseline(['name' => $name]);
        $baseline->forceFill([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'dates' => $tasks->mapWithKeys(fn (Task $t) => [$t->id => [$t->start_date?->toDateString(), $t->due_date?->toDateString()]])->all(),
            'finish_on' => $tasks->map(fn (Task $t) => self::end($t))->filter()->max(),
            'created_by' => $by?->id,
        ])->save();

        return $baseline;
    }

    /** Days the project's finish has moved since the baseline: positive is later. */
    public static function slip(Project $project, ScheduleBaseline $baseline): ?int
    {
        $finish = $project->tasks()->get(['id', 'start_date', 'due_date'])->map(fn (Task $t) => self::end($t))->filter()->max();

        return $finish === null || $baseline->finish_on === null ? null : (int) $baseline->finish_on->diffInDays($finish, false);
    }

    public static function start(Task $task): ?CarbonImmutable
    {
        $date = $task->start_date ?? $task->due_date;

        return $date === null ? null : CarbonImmutable::parse($date->toDateString());
    }

    public static function end(Task $task): ?CarbonImmutable
    {
        $date = $task->due_date ?? $task->start_date;

        return $date === null ? null : CarbonImmutable::parse($date->toDateString());
    }

    /** Days a task lasts, counting both ends. */
    public static function length(Task $task): int
    {
        return self::start($task) && self::end($task) ? (int) self::start($task)->diffInDays(self::end($task)) + 1 : 1;
    }
}
