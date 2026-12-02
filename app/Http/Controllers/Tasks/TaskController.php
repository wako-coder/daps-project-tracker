<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\TaskRequest;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Audit;
use App\Support\Notifications\Notifier;
use App\Support\Tasks\CustomFields;
use App\Support\Tasks\TaskList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * $task always belongs to $project, and $project to $organization: the route
 * group uses scoped bindings, so each is looked up through its parent.
 */
class TaskController extends Controller
{
    public function show(Organization $organization, Project $project, Task $task): View
    {
        $task->setRelation('project', $project)->load(['assignee', 'milestone', 'parent', 'subtasks.assignee']);
        $task->parent?->setRelation('project', $project);
        $task->subtasks->each->setRelation('project', $project);

        return view('tasks.show', [
            'organization' => $organization,
            'project' => $project,
            'task' => $task,
            'customFields' => CustomFields::for($project),
            'customValues' => CustomFields::values($task),
            'activity' => AuditEvent::with('actor')
                ->where('subject_type', 'task')
                ->where('subject_id', $task->getKey())
                ->latest('created_at')->latest('id')
                ->limit(20)->get(),
        ]);
    }

    public function store(TaskRequest $request, Organization $organization, Project $project): RedirectResponse
    {
        $task = DB::transaction(function () use ($request, $project) {
            $task = $project->tasks()->make($request->attributesForModel());
            $task->parent_id = $request->parentId();
            $task->save();

            // Added to, not replacing, any label an automation gave the new task.
            $this->syncLabels($task, $request->labelIds(), detach: false);
            CustomFields::save($task, $request->customValues(), $request->customFields());

            return $task;
        });

        if ($task->assignee_id !== null) {
            Notifier::taskAssigned($task, $request->user());
        }

        // A subtask is added from its parent's page, so that is where to go back to.
        return ($task->parent_id !== null
            ? redirect()->route('tasks.show', [$organization, $project, $task->parent_id])
            : redirect()->route('projects.show', [$organization, $project]))
            ->with('status', __('Task added.'));
    }

    public function edit(Organization $organization, Project $project, Task $task): View
    {
        return view('tasks.edit', [
            'organization' => $organization,
            'project' => $project,
            'task' => $task,
            ...TaskList::formOptions($organization, $project, $task),
        ]);
    }

    public function update(TaskRequest $request, Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $assigneeBefore = $task->assignee_id;

        DB::transaction(function () use ($request, $task) {
            $task->fill($request->attributesForModel());

            if ($request->sendsParent()) {
                $task->parent_id = $request->parentId();
            }

            $task->save();

            $this->syncLabels($task, $request->labelIds());
            CustomFields::save($task, $request->customValues(), $request->customFields());
        });

        if ($task->assignee_id !== null && $task->assignee_id !== $assigneeBefore) {
            Notifier::taskAssigned($task, $request->user());
        }

        return redirect()
            ->route('tasks.show', [$organization, $project, $task])
            ->with('status', __('Task updated.'));
    }

    public function destroy(Organization $organization, Project $project, Task $task): RedirectResponse
    {
        $task->delete();

        return redirect()
            ->route('projects.show', [$organization, $project])
            ->with('status', __('Task deleted.'));
    }

    /**
     * Replace the task's labels and note the change in the audit log.
     *
     * @param  list<int>|null  $labelIds  null leaves the labels as they are
     * @param  bool  $detach  false only adds, keeping labels already on the task
     */
    private function syncLabels(Task $task, ?array $labelIds, bool $detach = true): void
    {
        if ($labelIds === null) {
            return;
        }

        $before = $task->labels()->pluck('name')->all();
        $changes = $task->labels()->sync($labelIds, $detach);

        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            Audit::record($task->organization_id, 'task.labels_changed', $task, [
                'labels' => [implode(', ', $before) ?: null, implode(', ', $task->labels()->pluck('name')->all()) ?: null],
            ], $task->auditLabel(), $task->project_id);
        }
    }
}
