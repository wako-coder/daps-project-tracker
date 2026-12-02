<?php

namespace App\Support\Projects;

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Reports\EarnedValue;
use App\Support\Tasks\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every active project on one page, each with three lights:
 *
 *  - Schedule: red when the finish is more than a week later than the
 *    baseline or a task is more than a week overdue; amber for any slip or
 *    overdue task.
 *  - Budget: red when more is spent than budgeted or CPI is under 0.85;
 *    amber from 90% of the budget or a CPI under 1.
 *  - Risks: red with an open high risk (score 15 or more); amber with a
 *    medium one (8 to 14).
 */
class Portfolio
{
    /** @return Collection<int, array<string, mixed>> */
    public static function for(Organization $organization, CarbonImmutable $today): Collection
    {
        $projects = $organization->projects()->withCostTotals()->with('manager:id,name')
            ->whereNull('archived_at')->orderBy('name')->get();
        $ids = $projects->modelKeys();
        $day = $today->toDateString();

        $tasks = DB::table('tasks')->whereIn('project_id', $ids ?: [0])->groupBy('project_id')
            ->selectRaw('project_id, count(*) as total, count(*) filter (where status = ?) as done, count(*) filter (where status <> ? and due_date < ?) as overdue, min(due_date) filter (where status <> ? and due_date < ?) as oldest',
                [TaskStatus::Done->value, TaskStatus::Done->value, $day, TaskStatus::Done->value, $day])
            ->get()->keyBy('project_id');

        $risks = DB::table('risks')->whereIn('project_id', $ids ?: [0])->where('status', '!=', 'closed')->groupBy('project_id')
            ->selectRaw('project_id, count(*) filter (where likelihood * impact >= 15) as high, count(*) filter (where likelihood * impact between 8 and 14) as medium')
            ->get()->keyBy('project_id');

        $baselines = ScheduleBaseline::whereIn('project_id', $ids ?: [0])->orderByDesc('id')->get()->unique('project_id')->keyBy('project_id');

        return $projects->map(function (Project $project) use ($organization, $tasks, $risks, $baselines, $today, $day) {
            $t = $tasks[$project->id] ?? null;
            $r = $risks[$project->id] ?? null;
            $baseline = $baselines[$project->id] ?? null;

            $overdue = (int) ($t->overdue ?? 0);
            $oldestDays = $t?->oldest ? (int) CarbonImmutable::parse($t->oldest)->diffInDays($today) : 0;
            $slip = $baseline ? Schedule::slip($project, $baseline) : null;

            $budget = (int) $project->budget_santim;
            $spent = $project->spent();
            $cpi = EarnedValue::build($organization, $project, $day, $day)->cpi();

            return [
                'project' => $project,
                'total' => (int) ($t->total ?? 0),
                'done' => (int) ($t->done ?? 0),
                'overdue' => $overdue,
                'slip' => $slip,
                'baseline' => $baseline?->name,
                'schedule' => match (true) {
                    ($slip ?? 0) > 7 || $oldestDays > 7 => 'red',
                    ($slip ?? 0) > 0 || $overdue > 0 => 'amber',
                    default => 'green',
                },
                'budget_santim' => $budget,
                'spent' => $spent,
                'percent' => $budget > 0 ? intdiv($spent * 100, $budget) : null,
                'cpi' => $cpi,
                'budget' => match (true) {
                    ($budget > 0 && $spent > $budget) || ($cpi !== null && (float) $cpi < 0.85) => 'red',
                    ($budget > 0 && $spent * 10 >= $budget * 9) || ($cpi !== null && (float) $cpi < 1) => 'amber',
                    default => 'green',
                },
                'high_risks' => (int) ($r->high ?? 0),
                'medium_risks' => (int) ($r->medium ?? 0),
                'risks' => match (true) {
                    (int) ($r->high ?? 0) > 0 => 'red',
                    (int) ($r->medium ?? 0) > 0 => 'amber',
                    default => 'green',
                },
            ];
        })->toBase();
    }
}
