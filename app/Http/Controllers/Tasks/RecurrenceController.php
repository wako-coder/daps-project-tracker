<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRecurrence;
use App\Support\Tasks\Recurrences;
use App\Support\Tasks\TaskList;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Making a task repeat, changing how, and stopping it. Tasks already made stay. */
class RecurrenceController extends Controller
{
    public function store(Request $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        if ($task->recurrence_id !== null) {
            throw ValidationException::withMessages(['frequency' => __('This task was made by a repeat. Change the repeat on the task it copies.')]);
        }

        if ($task->due_date === null) {
            throw ValidationException::withMessages(['frequency' => __('Give the task a due date first: repeats are counted from it.')]);
        }

        $data = $request->validate([
            'frequency' => ['required', Rule::in(TaskRecurrence::FREQUENCIES)],
            'interval' => ['required', 'integer', 'between:1,12'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after:'.$task->due_date->toDateString()],
        ], ['ends_on.after' => __('The repeat must end after the task\'s due date.')]);

        $recurrence = TaskRecurrence::firstOrNew(['task_id' => $task->id]);
        $recurrence->fill($data + ['active' => true]);
        $recurrence->task_id = $task->id;
        $recurrence->project_id = $project->id;
        $recurrence->created_by ??= $request->user()->id;
        $recurrence->setRelation('task', $task->setRelation('project', $project));
        // From the pattern's own due date, or after the last occurrence already made.
        $last = Task::where('recurrence_id', $recurrence->id ?? 0)->max('due_date');
        $from = CarbonImmutable::parse($last ?? $task->due_date);
        $recurrence->next_due_on = $recurrence->after($from, $task->due_date->day);
        $recurrence->save();

        Recurrences::catchUp($recurrence, TaskList::today());

        return redirect()->route('tasks.show', [$organization, $project, $task])->with('status', __('The task now repeats.'));
    }

    public function destroy(Organization $organization, Project $project, Task $task): RedirectResponse
    {
        TaskRecurrence::where('task_id', $task->id)->firstOrFail()->delete();

        return redirect()->route('tasks.show', [$organization, $project, $task])->with('status', __('The task no longer repeats. Tasks already made stay.'));
    }
}
