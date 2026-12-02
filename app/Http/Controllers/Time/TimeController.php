<?php

namespace App\Http\Controllers\Time;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Time logged on projects, and what it costs at each member's hourly rate. */
class TimeController extends Controller
{
    public function project(Organization $organization, Project $project): View
    {
        $query = $project->timeEntries();

        return view('time.project', [
            'organization' => $organization,
            'project' => $project,
            'entries' => (clone $query)->with(['user:id,name', 'task:id,project_id,number,title'])->latest('spent_on')->latest('id')->paginate(25),
            'totals' => (clone $query)->selectRaw('coalesce(sum(minutes), 0) as minutes, coalesce(sum(cost_santim), 0) as cost')->first(),
            'byPerson' => (clone $query)->leftJoin('users', 'users.id', '=', 'time_entries.user_id')
                ->groupBy('users.name')->selectRaw('users.name, sum(minutes) as minutes, sum(cost_santim) as cost')->orderByDesc('minutes')->get(),
            'labourBudget' => (int) DB::table('budget_lines as l')->join('budget_categories as c', 'c.id', '=', 'l.budget_category_id')
                ->where('l.project_id', $project->id)->where('c.name', 'Labour')->value('l.amount_santim'),
            'tasks' => $project->tasks()->orderBy('number')->get(['id', 'project_id', 'number', 'title']),
            'myRate' => $this->rate($organization, auth()->user()),
        ]);
    }

    public function mine(Request $request, Organization $organization): View
    {
        $from = now($request->user()->timezone)->startOfWeek()->toDateString();

        $entries = TimeEntry::where('organization_id', $organization->id)->where('user_id', $request->user()->id)
            ->where('spent_on', '>=', now($request->user()->timezone)->subWeeks(4)->startOfWeek()->toDateString())
            ->with(['project:id,name,code', 'task:id,project_id,number,title'])->latest('spent_on')->latest('id')->get();

        return view('time.mine', [
            'organization' => $organization,
            'entries' => $entries,
            'thisWeek' => $entries->filter(fn (TimeEntry $entry) => $entry->spent_on->toDateString() >= $from)->sum('minutes'),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now($request->user()->timezone)->toDateString()],
            // "1.5" or "1:30" both mean an hour and a half.
            'hours' => ['required', 'string', 'regex:/^\d{1,2}([.,]\d{1,2}|:[0-5]\d)?$/'],
            'task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')->where('project_id', $project->id)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'hours.regex' => __('Enter the time as hours, such as 1.5 or 1:30.'),
            'task_id.exists' => __('Choose a task of this project.'),
            'spent_on.before_or_equal' => __('Time cannot be logged for a day that has not come yet.'),
        ]);

        $minutes = $this->minutes($data['hours']);

        if ($minutes < 1 || $minutes > 24 * 60) {
            throw ValidationException::withMessages(['hours' => __('Enter between a minute and 24 hours.')]);
        }

        $rate = $this->rate($organization, $request->user());

        $entry = $project->timeEntries()->create([
            'task_id' => $data['task_id'] ?? null,
            'user_id' => $request->user()->id,
            'spent_on' => $data['spent_on'],
            'minutes' => $minutes,
            'note' => $data['note'] ?? null,
            'hourly_rate_santim' => $rate,
            'cost_santim' => TimeEntry::cost($minutes, $rate),
        ]);

        Audit::record($organization, 'time.logged', $entry, ['minutes' => $minutes, 'cost_santim' => $entry->cost_santim], TimeEntry::hours($minutes).' '.$request->user()->name, $project->id);

        return back()->with('status', __(':hours logged.', ['hours' => TimeEntry::hours($minutes)]));
    }

    public function destroy(Request $request, Organization $organization, Project $project, int $entryId): RedirectResponse
    {
        $entry = $project->timeEntries()->findOrFail($entryId);

        // Your own entries, or anyone's if you manage the organization.
        abort_unless($entry->user_id === $request->user()->id || $request->user()->roleIn($organization)?->canManage(), 403);

        Audit::record($organization, 'time.deleted', $entry, ['minutes' => $entry->minutes], TimeEntry::hours($entry->minutes), $project->id);
        $entry->delete();

        return back()->with('status', __('Time entry deleted.'));
    }

    /** Managers set what an hour of a member's time costs. */
    public function rate(Organization $organization, ?User $user): int
    {
        return (int) DB::table('organization_user')->where('organization_id', $organization->id)->where('user_id', $user?->id)->value('hourly_rate_santim');
    }

    public function updateRate(Request $request, Organization $organization, User $user): RedirectResponse
    {
        $data = $request->validate(['hourly_rate' => ['nullable', 'string', 'regex:'.Money::PATTERN]], ['hourly_rate.regex' => __('Enter the rate in birr, such as 250 or 250.50.')]);

        $old = $this->rate($organization, $user);
        $new = filled($data['hourly_rate'] ?? null) ? Money::toSantim($data['hourly_rate']) : null;

        $organization->users()->updateExistingPivot($user->id, ['hourly_rate_santim' => $new]);
        Audit::record($organization, 'member.rate_changed', $user, ['hourly_rate_santim' => [$old, $new]], $user->email);

        return back()->with('status', __('Hourly rate saved. It applies to time logged from now on.'));
    }

    private function minutes(string $hours): int
    {
        if (str_contains($hours, ':')) {
            [$h, $m] = explode(':', $hours);

            return (int) $h * 60 + (int) $m;
        }

        return (int) round((float) str_replace(',', '.', $hours) * 60);
    }
}
