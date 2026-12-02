<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Task;
use App\Support\Tasks\TaskList;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The signed-in user's open tasks in one organization, grouped by how soon they are due. */
class MyTasksController extends Controller
{
    public function __invoke(Request $request, Organization $organization): View
    {
        // The tenant scope already limits Task to this organization; the
        // explicit condition says so at the place it matters.
        $tasks = Task::query()
            ->where('organization_id', $organization->getKey())
            ->where('assignee_id', $request->user()->getKey())
            ->where('status', '!=', TaskStatus::Done)
            ->with('project')
            ->orderByRaw('due_date ASC NULLS LAST')
            ->orderBy('id')
            ->paginate(25);

        $today = TaskList::today()->toDateString();
        $week = TaskList::today()->addDays(7)->toDateString();

        // Sorted by due date, so the groups come out in this order too.
        $groups = $tasks->getCollection()->groupBy(fn (Task $task) => match (true) {
            $task->due_date === null => 'none',
            $task->due_date->toDateString() < $today => 'overdue',
            $task->due_date->toDateString() === $today => 'today',
            $task->due_date->toDateString() <= $week => 'week',
            default => 'later',
        });

        return view('tasks.mine', [
            'organization' => $organization,
            'tasks' => $tasks,
            'groups' => $groups,
            'headings' => [
                'overdue' => __('Overdue'),
                'today' => __('Today'),
                'week' => __('This week'),
                'later' => __('Later'),
                'none' => __('No due date'),
            ],
        ]);
    }
}
