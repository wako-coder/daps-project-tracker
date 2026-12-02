<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\GuestInvitation;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectGuest;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Projects\GuestAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Who outside the organization follows a project. Managers only (see routes/tenant/guests.php). */
class ProjectGuestController extends Controller
{
    public function index(Organization $organization, Project $project): View
    {
        return view('projects.guests', [
            'organization' => $organization,
            'project' => $project,
            'allowed' => PlanLimits::for($organization)->allows('viewers'),
            'guests' => ProjectGuest::with('user:id,name,email')->where('project_id', $project->id)->get(),
            'invitations' => GuestInvitation::where('project_id', $project->id)->where('expires_at', '>', now())->get(),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        PlanLimits::for($organization)->ensureAllows('viewers', 'email');

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'can_comment' => ['boolean'],
        ]);

        if ($organization->users()->where('email', strtolower($data['email']))->exists()) {
            throw ValidationException::withMessages(['email' => __('This person is a member of the organization and sees the project already.')]);
        }

        $url = GuestAccess::invite($project, $data['email'], $request->boolean('can_comment'), $request->user());

        return back()->with('status', __('Invitation sent to :email. You can also give them this link yourself.', ['email' => $data['email']]))->with('guest_link', $url);
    }

    public function update(Request $request, Organization $organization, Project $project, int $guestId): RedirectResponse
    {
        $guest = ProjectGuest::where('project_id', $project->id)->findOrFail($guestId);
        $guest->update(['can_comment' => $request->boolean('can_comment')]);

        return back()->with('status', __('Saved.'));
    }

    public function destroy(Organization $organization, Project $project, int $guestId): RedirectResponse
    {
        $guest = ProjectGuest::with('user')->where('project_id', $project->id)->findOrFail($guestId);
        $guest->delete();
        Audit::record($organization, 'guest.removed', $guest->user, ['project' => $project->name], $guest->user?->email, $project->id);

        return back()->with('status', __('Guest removed. They can no longer see this project.'));
    }

    public function revoke(Organization $organization, Project $project, int $invitationId): RedirectResponse
    {
        GuestInvitation::where('project_id', $project->id)->findOrFail($invitationId)->delete();

        return back()->with('status', __('Invitation withdrawn.'));
    }
}
