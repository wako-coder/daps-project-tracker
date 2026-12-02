<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifications\Notifier;
use App\Support\Tasks\TaskList;
use App\Support\Tasks\Workload;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Who has how much work in the coming weeks. Everyone can look; managers set hours and move tasks. */
class WorkloadController extends Controller
{
    public function show(Request $request, Organization $organization): View
    {
        $projects = $organization->projects()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']);
        $projectId = $projects->contains('id', (int) $request->query('project')) ? (int) $request->query('project') : null;
        $workload = Workload::for($organization, TaskList::today(), $projectId);

        // One cell opened: its tasks, to see or move.
        $member = $workload['rows']->firstWhere('member.id', (int) $request->query('member'))['member'] ?? null;
        $week = collect($workload['weeks'])->search(fn ($w) => $w->toDateString() === $request->query('week'));
        $cellTasks = $member !== null && $week !== false ? $this->cellTasks($member->id, $workload['weeks'], $week, $projectId) : null;

        return view('workload.show', [
            'organization' => $organization,
            'projects' => $projects,
            'projectId' => $projectId,
            'weeks' => $workload['weeks'],
            'rows' => $workload['rows'],
            'openMember' => $member,
            'openWeek' => $week === false ? null : $workload['weeks'][$week],
            'cellTasks' => $cellTasks,
            'members' => $workload['rows']->pluck('member'),
        ]);
    }

    public function reassign(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'task_id' => ['required', 'integer'],
            'assignee_id' => ['required', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->id)->whereNot('role', 'viewer')],
        ], ['assignee_id.exists' => __('Choose a member who can work on tasks.')]);

        $task = Task::findOrFail($data['task_id']);
        $task->update(['assignee_id' => $data['assignee_id']]);
        Notifier::taskAssigned($task, $request->user());

        return back()->with('status', __(':task moved to :name.', ['task' => $task->reference(), 'name' => User::find($data['assignee_id'])->name]));
    }

    public function capacity(Request $request, Organization $organization, User $user): RedirectResponse
    {
        $data = $request->validate(['hours' => ['required', 'string', 'regex:'.TimeEntry::HOURS_PATTERN]], ['hours.regex' => __('Enter the hours a week, such as 40 or 37.5.')]);
        $minutes = min(TimeEntry::minutesFrom($data['hours']), 7 * 24 * 60);

        $old = (int) $organization->users()->whereKey($user->id)->firstOrFail()->pivot->weekly_capacity_minutes;
        $organization->users()->updateExistingPivot($user->id, ['weekly_capacity_minutes' => $minutes]);
        Audit::record($organization, 'member.capacity_changed', $user, ['weekly_capacity_minutes' => [$old, $minutes]], $user->email);

        return back()->with('status', __('Hours a week saved for :name.', ['name' => $user->name]));
    }

    /** @param  list<CarbonImmutable>  $weeks */
    private function cellTasks(int $memberId, array $weeks, int $index, ?int $projectId)
    {
        $week = $weeks[$index];

        return Task::with('project:id,code,name')
            ->where('assignee_id', $memberId)
            ->where('status', '!=', TaskStatus::Done)
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where('due_date', '<', $week->addWeek()->toDateString())
            ->when($index > 0, fn ($q) => $q->where('due_date', '>=', $week->toDateString()))
            ->orderBy('due_date')->get();
    }
}
