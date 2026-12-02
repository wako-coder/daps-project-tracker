<?php

namespace App\Support\Tasks;

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who has how much work in which week: the estimated hours of each member's
 * open tasks, by the week they are due, against the hours they have.
 *
 * A task without an estimate counts as one hour. Open tasks already overdue
 * count in the current week, since that work is still waiting.
 */
class Workload
{
    public const WEEKS = 6;

    /** Minutes a task without an estimate counts for. */
    public const DEFAULT_MINUTES = 60;

    /**
     * @return array{weeks: list<CarbonImmutable>, rows: Collection<int, array<string, mixed>>}
     */
    public static function for(Organization $organization, CarbonImmutable $today, ?int $projectId = null): array
    {
        $first = $today->startOfWeek(CarbonImmutable::MONDAY);
        $weeks = array_map(fn (int $i) => $first->addWeeks($i), range(0, self::WEEKS - 1));
        $end = $first->addWeeks(self::WEEKS)->toDateString();

        $members = $organization->users()->wherePivot('role', '!=', 'viewer')->orderBy('name')
            ->get(['users.id', 'users.name'])
            ->each(fn ($user) => $user->capacity = (int) $user->pivot->weekly_capacity_minutes);

        $tasks = Task::query()
            ->whereIn('assignee_id', $members->modelKeys())
            ->where('status', '!=', TaskStatus::Done)
            ->whereNotNull('due_date')->where('due_date', '<', $end)
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->get(['id', 'assignee_id', 'due_date', 'estimate_minutes']);

        $logged = DB::table('time_entries')
            ->where('organization_id', $organization->id)
            ->whereBetween('spent_on', [$first->toDateString(), $first->addDays(6)->toDateString()])
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->groupBy('user_id')->selectRaw('user_id, sum(minutes) as minutes')->pluck('minutes', 'user_id');

        $rows = $members->map(function ($member) use ($tasks, $weeks, $first, $logged) {
            $cells = [];
            foreach ($weeks as $i => $week) {
                $mine = $tasks->where('assignee_id', $member->id)->filter(function (Task $task) use ($i, $week, $first) {
                    $due = $task->due_date->toDateString();

                    return $i === 0
                        ? $due < $first->addWeek()->toDateString()
                        : $due >= $week->toDateString() && $due < $week->addWeek()->toDateString();
                });
                $minutes = (int) $mine->sum(fn (Task $t) => $t->estimate_minutes ?? self::DEFAULT_MINUTES);

                $cells[] = [
                    'week' => $week,
                    'tasks' => $mine->count(),
                    'minutes' => $minutes,
                    'level' => self::level($minutes, $member->capacity),
                ];
            }

            return ['member' => $member, 'capacity' => $member->capacity, 'logged' => (int) ($logged[$member->id] ?? 0), 'cells' => $cells];
        });

        return ['weeks' => $weeks, 'rows' => $rows];
    }

    /** under 80% of capacity: ok; 80–100%: full; over: over. */
    public static function level(int $minutes, int $capacity): string
    {
        if ($capacity <= 0) {
            return $minutes > 0 ? 'over' : 'ok';
        }

        return match (true) {
            $minutes > $capacity => 'over',
            $minutes >= 0.8 * $capacity => 'full',
            default => 'ok',
        };
    }
}
