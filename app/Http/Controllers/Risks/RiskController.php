<?php

namespace App\Http\Controllers\Risks;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Risk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A project's register of risks and issues. Everyone reads it; writers keep it. */
class RiskController extends Controller
{
    public const STATUSES = ['open', 'mitigating', 'closed'];

    public function index(Request $request, Organization $organization, Project $project): View
    {
        $showClosed = $request->boolean('closed');

        $risks = $project->risks()->with('owner:id,name')
            ->when(! $showClosed, fn ($query) => $query->where('status', '!=', 'closed'))
            ->orderByRaw("case status when 'closed' then 1 else 0 end")
            ->orderByRaw('likelihood * impact desc')->orderBy('id')
            ->paginate(25)->withQueryString();

        $open = $project->risks()->where('status', '!=', 'closed')->get(['likelihood', 'impact', 'kind']);

        return view('risks.index', [
            'organization' => $organization,
            'project' => $project,
            'risks' => $risks,
            'showClosed' => $showClosed,
            'counts' => [
                'high' => $open->filter(fn ($r) => $r->likelihood * $r->impact >= 15)->count(),
                'medium' => $open->filter(fn ($r) => $r->likelihood * $r->impact >= 8 && $r->likelihood * $r->impact < 15)->count(),
                'low' => $open->filter(fn ($r) => $r->likelihood * $r->impact < 8)->count(),
                'issues' => $open->where('kind', 'issue')->count(),
            ],
            'members' => $organization->users()->orderBy('name')->get(['users.id', 'users.name']),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $risk = $project->risks()->make($this->validated($request, $organization));
        $risk->created_by = $request->user()->id;
        $risk->save();

        return redirect()->route('risks.index', [$organization, $project])->with('status', __('Added to the register.'));
    }

    public function edit(Organization $organization, Project $project, Risk $risk): View
    {
        return view('risks.edit', [
            'organization' => $organization,
            'project' => $project,
            'risk' => $risk,
            'members' => $organization->users()->orderBy('name')->get(['users.id', 'users.name']),
        ]);
    }

    public function update(Request $request, Organization $organization, Project $project, Risk $risk): RedirectResponse
    {
        $risk->update($this->validated($request, $organization));

        return redirect()->route('risks.index', [$organization, $project])->with('status', __('Register entry updated.'));
    }

    public function destroy(Organization $organization, Project $project, Risk $risk): RedirectResponse
    {
        $risk->delete();

        return redirect()->route('risks.index', [$organization, $project])->with('status', __('Register entry deleted.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Organization $organization): array
    {
        return $request->validate([
            'kind' => ['required', Rule::in(['risk', 'issue'])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'likelihood' => ['required_if:kind,risk', 'nullable', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'response' => ['nullable', 'string', 'max:5000'],
            // The person responsible must be a member of this organization.
            'owner_id' => ['nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->id)],
            'review_date' => ['nullable', 'date_format:Y-m-d'],
        ], ['owner_id.exists' => __('Choose a member of this organization.')]) + ['likelihood' => 5];
    }
}
