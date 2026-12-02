<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Models\Task;
use App\Support\Billing\PlanLimits;
use App\Support\Tasks\Dependencies;
use App\Support\Tasks\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The timeline (Gantt) view of a project, and the links between its tasks. */
class TimelineController extends Controller
{
    public function show(Request $request, Organization $organization, Project $project): View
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

        $links = DB::table('task_dependencies')->whereIn('task_id', $tasks->pluck('id'))->get(['task_id', 'depends_on_id']);
        $waits = $links->groupBy('task_id');
        $byId = $tasks->keyBy('id');
        $slack = Schedule::slack($dated, $links);
        $dependentCount = $links->countBy('depends_on_id');

        $baselines = PlanLimits::for($organization)->allows('baselines')
            ? ScheduleBaseline::where('project_id', $project->id)->latest('id')->get()
            : collect();
        $baseline = $request->query('baseline') === 'none' ? null
            : ($baselines->firstWhere('id', (int) $request->query('baseline')) ?? $baselines->first());
        $baseBar = function (Task $task) use ($baseline, $at, $days) {
            [$from, $to] = $baseline?->dates[$task->id] ?? [null, null];
            if ($from === null && $to === null) {
                return null;
            }
            $from = CarbonImmutable::parse($from ?? $to);
            $to = CarbonImmutable::parse($to ?? $from);

            return ['left' => $at($from), 'width' => max(round(($from->diffInDays($to) + 1) / $days * 100, 3), 100 / $days), 'from' => $from, 'to' => $to];
        };

        $rows = $dated->map(function (Task $task) use ($at, $days, $waits, $byId, $today, $slack, $dependentCount, $baseBar) {
            $from = CarbonImmutable::parse($task->start_date ?? $task->due_date);
            $to = CarbonImmutable::parse($task->due_date ?? $task->start_date);

            return [
                'task' => $task,
                'left' => $at($from),
                'width' => max(round(($from->diffInDays($to) + 1) / $days * 100, 3), 100 / $days),
                'overdue' => $task->status !== TaskStatus::Done && $to->lt($today),
                'waits_for' => collect($waits[$task->id] ?? [])->map(fn ($link) => $byId[$link->depends_on_id] ?? null)->filter()->values(),
                'slack' => $slack[$task->id] ?? null,
                'critical' => ($slack[$task->id] ?? 1) <= 0 && $task->status !== TaskStatus::Done,
                'dependents' => (int) ($dependentCount[$task->id] ?? 0),
                'baseline' => $baseBar($task),
            ];
        });

        $weeks = [];
        // About ten labels at most, so they stay readable on a long project.
        $step = max(1, (int) ceil($days / 7 / 10));
        for ($week = $start; $week->lte($end); $week = $week->addWeeks($step)) {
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
            'days' => $days,
            'windowStart' => $start,
            'baselines' => $baselines,
            'baseline' => $baseline,
            'slip' => $baseline ? Schedule::slip($project, $baseline) : null,
        ]);
    }

    /** New dates for a task, from dragging its bar or from the dates form. */
    public function dates(Request $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', ...($request->filled('start_date') ? ['after_or_equal:start_date'] : [])],
        ], ['due_date.after_or_equal' => __('The due date cannot be before the start date.')]);

        $moved = Schedule::move($task, $data['start_date'] ?? null, $data['due_date'] ?? null, $request->boolean('shift_dependents'));

        return redirect()->route('tasks.timeline', [$organization, $project, 'baseline' => $request->query('baseline')])
            ->with('status', $moved === []
                ? __(':task moved.', ['task' => $task->reference()])
                : trans_choice('{1} :task moved, and 1 task that waits for it.|[2,*] :task moved, and :count tasks that wait for it.', count($moved), ['task' => $task->reference()]));
    }

    public function saveBaseline(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $baseline = Schedule::saveBaseline($project, $data['name'], $request->user());

        return redirect()->route('tasks.timeline', [$organization, $project, 'baseline' => $baseline->id])->with('status', __('Baseline saved.'));
    }

    public function deleteBaseline(Organization $organization, Project $project, int $baselineId): RedirectResponse
    {
        ScheduleBaseline::where('project_id', $project->id)->findOrFail($baselineId)->delete();

        return redirect()->route('tasks.timeline', [$organization, $project])->with('status', __('Baseline deleted.'));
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
