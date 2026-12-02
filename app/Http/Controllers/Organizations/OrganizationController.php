<?php

namespace App\Http\Controllers\Organizations;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Audit;
use App\Support\Organizations\InvitationMailer;
use App\Support\Organizations\Onboarding;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function index(Request $request): View
    {
        // Through the membership relation, never Organization::all().
        // This page spans every organization the user belongs to, so no single
        // tenant is selected. The query starts from the user's own memberships,
        // which is what limits it; the counts need to see inside each of those.
        $organizations = Tenant::bypass(fn () => $request->user()
            ->organizations()
            ->withCount(['projects', 'users'])
            ->orderBy('name')
            ->paginate(24));

        return view('organizations.index', ['organizations' => $organizations]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sample' => ['nullable', 'boolean'],
            // The kind of work, from the first-time setup: leads straight to a first project from the matching template.
            'kind' => ['nullable', 'in:construction,ngo,other'],
        ]);

        // The creator becomes the first admin; both rows or neither.
        $organization = DB::transaction(function () use ($request, $data) {
            $organization = Organization::create(['name' => $data['name']]);
            $organization->users()->attach($request->user(), ['role' => Role::Owner->value]);

            // The new organization becomes the tenant for the rest of this request.
            Tenant::run($organization, function () use ($organization, $request, $data) {
                Audit::record($organization, 'organization.created', $organization, [], $organization->name);

                if ($data['sample'] ?? false) {
                    Onboarding::createSampleProject($organization, $request->user());
                }
            });

            return $organization;
        });

        $request->user()->forceFill(['default_organization_id' => $organization->getKey()])->save();

        if (($data['kind'] ?? null) !== null && ! ($data['sample'] ?? false)) {
            $template = ['construction' => 'builtin:building', 'ngo' => 'builtin:ngo'][$data['kind']] ?? null;

            return redirect()
                ->route('projects.create', $template ? [$organization, 'template' => $template] : [$organization])
                ->with('status', __('Organization created. Now set up its first project.'));
        }

        return redirect()
            ->route('organizations.show', $organization)
            ->with('status', __('Organization created.'));
    }

    /** Make this organization the one the app opens after log-in, and go to its dashboard. */
    public function switch(Request $request, Organization $organization): RedirectResponse
    {
        $request->user()->forceFill(['default_organization_id' => $organization->getKey()])->save();

        return redirect()->route('dashboard.show', $organization);
    }

    public function show(Organization $organization): View
    {
        return view('organizations.show', [
            'organization' => $organization,
            'projects' => $organization->projects()->withCostTotals()->withCount('tasks')->orderBy('name')->paginate(25, pageName: 'projects_page')->withQueryString(),
            'members' => $organization->users()->orderBy('name')->paginate(25, pageName: 'members_page')->withQueryString(),
            'invitations' => $organization->invitations()->where('expires_at', '>', now())->orderBy('email')->get(),
            'invitationsEnabled' => InvitationMailer::enabled(),
            'roles' => Role::assignable(),
        ]);
    }
}
