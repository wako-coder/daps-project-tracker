<?php

namespace App\Livewire;

use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Tenant;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A project's tasks as three columns that writers can drag cards between.
 *
 * Livewire sends its updates to /livewire/update, a URL with no
 * {organization} in it, so the SetTenantContext and `member` middleware do
 * nothing for them: no tenant is set and row-level security hides every row.
 * This component therefore does the middleware's job itself, on every
 * render and every action (see inTenant): it reads the signed-in user's
 * membership from the database, and only then works inside that tenant.
 *
 * The two ids are locked: the browser cannot change them between requests.
 */
class TaskBoard extends Component
{
    #[Locked]
    public int $organizationId;

    #[Locked]
    public int $projectId;

    public function mount(int $organizationId, int $projectId): void
    {
        $this->organizationId = $organizationId;
        $this->projectId = $projectId;
    }

    /**
     * Move a card. $position is the 0-based place in the destination column;
     * anything past the end means "last".
     */
    public function move(int $taskId, string $status, int $position): void
    {
        $this->inTenant(function (Role $role, Project $project) use ($taskId, $status, $position) {
            abort_unless($role->canWrite(), 403);

            $status = TaskStatus::tryFrom($status);
            abort_if($status === null, 422);

            DB::transaction(function () use ($project, $taskId, $status, $position) {
                // Locking the project row makes two moves on one board wait for each other.
                DB::table('projects')->where('id', $project->getKey())->lockForUpdate()->value('id');

                // Only a task of this project: an id from anywhere else is not found.
                $task = $project->tasks()->find($taskId);
                abort_if($task === null, 404);

                $from = $task->status;

                $column = $project->tasks()
                    ->where('status', $status)
                    ->whereKeyNot($task->getKey())
                    ->orderBy('position')->orderBy('id')
                    ->pluck('id')->all();

                array_splice($column, max(0, min($position, count($column))), 0, [$task->getKey()]);

                // Through the model, so completed_at follows and the change is audited.
                $task->update(['status' => $status]);

                $this->renumber($project, $column);

                if ($from !== $status) {
                    $this->renumber($project, $project->tasks()->where('status', $from)->orderBy('position')->orderBy('id')->pluck('id')->all());
                }
            });
        });
    }

    public function render(): View
    {
        // Everything the view prints is loaded here, inside the tenant: the
        // view itself is rendered after this method returns, outside it.
        return $this->inTenant(function (Role $role, Project $project) {
            $tasks = $project->tasks()
                ->with('assignee:id,name')
                ->orderBy('position')->orderBy('id')
                ->get()
                ->each->setRelation('project', $project)
                ->groupBy(fn (Task $task) => $task->status->value);

            return view('livewire.task-board', [
                'columns' => collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status) => [$status->value => $tasks->get($status->value, collect())]),
                'statuses' => TaskStatus::cases(),
                'canWrite' => $role->canWrite(),
            ]);
        });
    }

    /**
     * Run $work for this component's organization, after checking in the
     * database that the signed-in user belongs to it. $work receives the
     * user's role and the project, looked up inside the tenant. Anyone else,
     * or a project that is not this organization's, gets a 404.
     */
    private function inTenant(Closure $work): mixed
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        // Memberships are readable by their own user without a tenant.
        $role = Tenant::scoped(null, $user->getKey(), function () use ($user) {
            $organization = Organization::find($this->organizationId);

            return $organization === null ? null : $user->roleIn($organization);
        });
        abort_if($role === null, 404);

        return Tenant::scoped($this->organizationId, $user->getKey(), function () use ($work, $role) {
            $project = Project::whereKey($this->projectId)->where('organization_id', $this->organizationId)->first();
            abort_if($project === null, 404);

            return $work($role, $project);
        });
    }

    /**
     * Number the given tasks 1, 2, 3 ... in one statement.
     *
     * @param  list<int>  $taskIds  in their new order
     */
    private function renumber(Project $project, array $taskIds): void
    {
        if ($taskIds === []) {
            return;
        }

        $rows = implode(', ', array_fill(0, count($taskIds), '(?::bigint, ?::integer)'));
        $bindings = [];

        foreach (array_values($taskIds) as $index => $id) {
            array_push($bindings, $id, $index + 1);
        }

        DB::update(
            "UPDATE tasks SET position = moved.position FROM (VALUES {$rows}) AS moved (id, position) WHERE tasks.id = moved.id AND tasks.project_id = ?",
            [...$bindings, $project->getKey()],
        );
    }
}
