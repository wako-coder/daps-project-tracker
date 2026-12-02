<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Tasks\TaskList;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A project's tasks on a month grid, by due date. */
class TaskCalendarController extends Controller
{
    public function __invoke(Request $request, Organization $organization, Project $project): View
    {
        $today = TaskList::today();
        $month = $this->month($request->query('month')) ?? $today->startOfMonth();

        // Whole weeks, Monday to Sunday, covering the month.
        $from = $month->startOfWeek(CarbonInterface::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        $withProject = fn (Task $task) => $task->setRelation('project', $project);

        $due = $project->tasks()
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('due_date')->orderBy('number')
            ->get()
            ->each($withProject)
            ->groupBy(fn (Task $task) => $task->due_date->toDateString());

        $undated = $project->tasks()->whereNull('due_date')->orderBy('number')->paginate(25)->withQueryString();
        $undated->each($withProject);

        $weeks = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $weeks[intdiv((int) $from->diffInDays($day), 7)][] = $day;
        }

        return view('tasks.calendar', [
            'organization' => $organization,
            'project' => $project,
            'month' => $month,
            'today' => $today->toDateString(),
            'weeks' => $weeks,
            'due' => $due,
            'undated' => $undated,
            'previous' => $month->subMonth()->format('Y-m'),
            'next' => $month->addMonth()->format('Y-m'),
        ]);
    }

    /** The first day of ?month=YYYY-MM, or null when it is missing or not a month. */
    private function month(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $parts) || (int) $parts[1] < 1970 || (int) $parts[1] > 2200) {
            return null;
        }

        return CarbonImmutable::create((int) $parts[1], (int) $parts[2], 1, 0, 0, 0, TaskList::today()->timezone);
    }
}
