<?php

namespace App\Support\Tasks;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links between tasks: a task waits for its prerequisites to be done.
 *
 * Rules: both tasks are in the same project; a task never waits for itself;
 * and no chain of links may come back to where it started (a task that
 * waits, through others, for itself could never begin).
 */
final class Dependencies
{
    public static function add(Task $task, Task $prerequisite): void
    {
        if ($task->project_id !== $prerequisite->project_id) {
            throw ValidationException::withMessages(['depends_on_id' => __('Choose a task of the same project.')]);
        }

        if ($task->is($prerequisite)) {
            throw ValidationException::withMessages(['depends_on_id' => __('A task cannot wait for itself.')]);
        }

        DB::transaction(function () use ($task, $prerequisite) {
            // One change to the links of a project at a time, so two people cannot together make a loop.
            DB::table('projects')->where('id', $task->project_id)->lockForUpdate()->value('id');

            if (self::reaches($prerequisite->id, $task->id, $task->project_id)) {
                throw ValidationException::withMessages(['depends_on_id' => __(':task already waits, through other tasks, for this one. Linking them would make a loop.', ['task' => $prerequisite->reference()])]);
            }

            $inserted = DB::table('task_dependencies')->insertOrIgnore([
                'organization_id' => $task->organization_id,
                'task_id' => $task->id,
                'depends_on_id' => $prerequisite->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted) {
                Audit::record($task->organization_id, 'task.dependency_added', $task, ['waits_for' => $prerequisite->reference()], $task->title, $task->project_id);
            }
        });
    }

    public static function remove(Task $task, Task $prerequisite): void
    {
        $deleted = DB::table('task_dependencies')->where('task_id', $task->id)->where('depends_on_id', $prerequisite->id)->delete();

        if ($deleted) {
            Audit::record($task->organization_id, 'task.dependency_removed', $task, ['waits_for' => $prerequisite->reference()], $task->title, $task->project_id);
        }
    }

    /** Whether $from waits, directly or through other tasks, for $to. */
    private static function reaches(int $from, int $to, int $projectId): bool
    {
        $edges = DB::table('task_dependencies as d')->join('tasks as t', 't.id', '=', 'd.task_id')
            ->where('t.project_id', $projectId)->get(['d.task_id', 'd.depends_on_id'])
            ->groupBy('task_id')->map(fn (Collection $rows) => $rows->pluck('depends_on_id')->all());

        $seen = [];
        $stack = [$from];

        while ($stack !== []) {
            $current = array_pop($stack);

            if ($current === $to) {
                return true;
            }

            if (isset($seen[$current])) {
                continue;
            }

            $seen[$current] = true;
            array_push($stack, ...($edges[$current] ?? []));
        }

        return false;
    }

    /**
     * For each of the given tasks, the prerequisites that are not done yet.
     *
     * @param  list<int>  $taskIds
     * @return array<int, list<object{id: int, number: int, title: string, code: string}>>
     */
    public static function openPrerequisites(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        return DB::table('task_dependencies as d')
            ->join('tasks as p', 'p.id', '=', 'd.depends_on_id')
            ->join('projects as pr', 'pr.id', '=', 'p.project_id')
            ->whereIn('d.task_id', $taskIds)
            ->where('p.status', '!=', TaskStatus::Done->value)
            ->orderBy('p.number')
            ->get(['d.task_id', 'p.id', 'p.number', 'p.title', 'pr.code'])
            ->groupBy('task_id')->map(fn (Collection $rows) => $rows->all())->all();
    }
}
