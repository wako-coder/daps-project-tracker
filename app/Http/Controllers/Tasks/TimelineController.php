<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Tasks\Dependencies;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The timeline (Gantt) view of a project, and the links between its tasks. */
class TimelineController extends Controller
{
    public function show(Organization $organization, Project $project): View
    {
        $tasks = $project->tasks()->with('assignee:id,name')->orderByRaw('coalesce(start_date, due_date) nulls last')->orderBy('number')->get();
        $dated = $tasks->filter(fn (Task $task) => $task->start_date || $task->due_date)->values();
        $milestones = $project->milestones()->whereNotNull('due_date')->get();

        // The window: from the earliest date to the latest, padded to whole weeks starting on Monday.
        $dates = collect([$project->start_date, $project->end_date])
            ->merge($dated->flatMap(fn (Task $task) => [$task->start_date, $task->due_date]))
            ->merge($milestones->pluck('due_date'))
            ->filter()->map(fn ($date) => CarbonImmutable::parse($date)->startOfDay());

        $today = CarbonImmutable::today(auth()->user()->timezone);
        $start = ($dates->min() ?? $today)->startOfWeek();
        $end = ($dates->max() ?? $today->addWeeks(4))->endOfWeek()->startOfDay();
        $days = max(7, $start->diffInDays($end) + 1);

        $at = fn ($date) => round($start->diffInDays(CarbonImmutable::parse($date)->startOfDay()) / $days * 100, 3);

        $waits = DB::table('task_dependencies')->whereIn('task_id', $tasks->pluck('id'))->get(['task_id', 'depends_on_id'])->groupBy('task_id');
        $byId = $tasks->keyBy('id');

        $rows = $dated->map(function (Task $task) use ($at, $days, $waits, $byId, $today) {
            $from = CarbonImmutable::parse($task->start_date ?? $task->due_date);
            $to = CarbonImmutable::parse($task->due_date ?? $task->start_date);

            return [
                'task' => $task,
                'left' => $at($from),
                'width' => max(round(($from->diffInDays($to) + 1) / $days * 100, 3), 100 / $days),
                'overdue' => $task->status !== TaskStatus::Done && $to->lt($today),
                'waits_for' => collect($waits[$task->id] ?? [])->map(fn ($link) => $byId[$link->depends_on_id] ?? null)->filter()->values(),
            ];
        });

        $weeks = [];
        for ($week = $start; $week->lte($end); $week = $week->addWeek()) {
            $weeks[] = ['label' => $week->format('j M'), 'left' => $at($week)];
        }

        return view('tasks.timeline', [
            'organization' => $organization,
            'project' => $project,
            'rows' => $rows,
            'undated' => $tasks->reject(fn (Task $task) => $task->start_date || $task->due_date)->values(),
            'milestones' => $milestones->map(fn ($milestone) => ['milestone' => $milestone, 'left' => $at($milestone->due_date)]),
            'weeks' => $weeks,
            'todayLeft' => $today->betweenIncluded($start, $end) ? $at($today) : null,
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $data = $request->validate(['depends_on_id' => ['required', 'integer']]);

        // Looked up through the project, so a task of another project or organization is not found.
        $prerequisite = $project->tasks()->find($data['depends_on_id']);

        if ($prerequisite === null) {
            return back()->withErrors(['depends_on_id' => __('Choose a task of the same project.')]);
        }

        Dependencies::add($task, $prerequisite);

        return back()->with('status', __(':task now waits for :other.', ['task' => $task->reference(), 'other' => $prerequisite->reference()]));
    }

    public function destroy(Organization $organization, Project $project, Task $task, int $prerequisiteId): RedirectResponse
    {
        Dependencies::remove($task, $project->tasks()->findOrFail($prerequisiteId));

        return back()->with('status', __('Link removed.'));
    }
}
