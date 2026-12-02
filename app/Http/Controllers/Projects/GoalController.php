<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Goal;
use App\Models\GoalUpdate;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The organization's goals. Everyone sees them; managers set them; the
 * goal's owner (or a manager) checks in on progress.
 */
class GoalController extends Controller
{
    public function index(Request $request, Organization $organization): View
    {
        $showPast = $request->boolean('past');

        return view('goals.index', [
            'organization' => $organization,
            'showPast' => $showPast,
            'goals' => Goal::with('owner:id,name')
                ->when(! $showPast, fn ($q) => $q->where('period_end', '>=', now()->subDays(30)->toDateString()))
                ->orderBy('period_end')->orderBy('id')->get(),
            ...$this->options($organization),
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        [$data, $projectIds] = $this->validated($request, $organization);

        DB::transaction(function () use ($request, $organization, $data, $projectIds) {
            $goal = new Goal($data);
            $goal->organization_id = $organization->id;
            $goal->created_by = $request->user()->id;
            $goal->save();
            $goal->syncProjects($projectIds);
        });

        return redirect()->route('goals.index', $organization)->with('status', __('Goal added.'));
    }

    public function show(Organization $organization, int $goalId): View
    {
        $goal = Goal::with(['owner:id,name', 'updates.user:id,name'])->findOrFail($goalId);

        return view('goals.show', [
            'organization' => $organization,
            'goal' => $goal,
            'linked' => $organization->projects()->whereKey($goal->projectIds() ?: [0])->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])->orderBy('name')->get(),
            'canCheckIn' => request()->user()->can('manage', $organization) || $goal->owner_id === request()->user()->id,
            ...$this->options($organization),
        ]);
    }

    public function update(Request $request, Organization $organization, int $goalId): RedirectResponse
    {
        $goal = Goal::findOrFail($goalId);
        [$data, $projectIds] = $this->validated($request, $organization);

        DB::transaction(function () use ($goal, $data, $projectIds) {
            $goal->update($data);
            $goal->syncProjects($projectIds);
        });

        return redirect()->route('goals.show', [$organization, $goal->id])->with('status', __('Goal saved.'));
    }

    public function destroy(Organization $organization, int $goalId): RedirectResponse
    {
        Goal::findOrFail($goalId)->delete();

        return redirect()->route('goals.index', $organization)->with('status', __('Goal deleted.'));
    }

    /** A check-in: where the goal stands now, with a note. */
    public function checkIn(Request $request, Organization $organization, int $goalId): RedirectResponse
    {
        $goal = Goal::findOrFail($goalId);
        abort_unless($request->user()->can('manage', $organization) || $goal->owner_id === $request->user()->id, 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(Goal::STATUSES)],
            'value' => [$goal->measure === 'number' ? 'required' : 'nullable', 'integer', 'between:0,999999999999'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $goal, $data) {
            $update = new GoalUpdate(['status' => $data['status'], 'note' => $data['note'] ?? null, 'value' => $goal->measure === 'number' ? (int) $data['value'] : null]);
            $update->goal_id = $goal->id;
            $update->user_id = $request->user()->id;
            $update->save();

            $goal->update(['status' => $data['status']] + ($goal->measure === 'number' ? ['current' => (int) $data['value']] : []));
        });

        return back()->with('status', __('Check-in saved.'));
    }

    /** @return array<string, mixed> */
    private function options(Organization $organization): array
    {
        return [
            'members' => $organization->users()->orderBy('name')->get(['users.id', 'users.name']),
            'projects' => $organization->projects()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
        ];
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function validated(Request $request, Organization $organization): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->id)],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'measure' => ['required', Rule::in(['projects', 'number'])],
            'unit' => ['nullable', 'string', 'max:30'],
            'target' => ['required_if:measure,number', 'nullable', 'integer', 'between:1,999999999999'],
            'project_ids' => ['nullable', 'array', 'max:100'],
            'project_ids.*' => ['integer', Rule::exists('projects', 'id')->where('organization_id', $organization->id)],
        ], ['owner_id.exists' => __('Choose a member of this organization.'), 'project_ids.*.exists' => __('Choose projects of this organization.')]);

        $projectIds = array_values(array_unique(array_map('intval', $data['project_ids'] ?? [])));
        unset($data['project_ids']);

        if ($data['measure'] === 'projects') {
            $data['target'] = 100;
            $data['unit'] = null;
        }

        return [$data, $projectIds];
    }
}
