<?php

namespace App\Http\Controllers\Organizations;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\Organization;
use App\Models\User;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Notifications\Notifier;
use App\Support\Organizations\InvitationMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin-only (see routes/web.php). {user} is resolved through
 * $organization->users(), so it is always an existing member of this organization.
 */
class MemberController extends Controller
{
    public function store(Request $request, Organization $organization, InvitationMailer $mailer): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)->only(Role::assignable())],
        ]);

        $email = Str::lower(trim($data['email']));

        if ($data['role'] === Role::Viewer->value) {
            PlanLimits::for($organization)->ensureAllows('viewers', 'role');
        }

        if (! $organization->users()->where('email', $email)->exists()) {
            PlanLimits::for($organization)->ensureCanAddMember();
        }
        $user = User::where('email', $email)->first();

        if ($user === null) {
            return $this->invite($request, $organization, $mailer, $email, Role::from($data['role']));
        }

        if ($organization->users()->whereKey($user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'email' => __('That person is already a member.'),
            ]);
        }

        $organization->users()->attach($user, ['role' => $data['role']]);

        // An earlier invitation to this address is no longer needed.
        $organization->invitations()->where('email', $email)->delete();
        Audit::record($organization, 'member.added', $user, ['role' => $data['role']], $user->email);
        Notifier::memberAdded($user, $organization, $request->user());

        return back()->with('status', __(':name added as :role.', ['name' => $user->name, 'role' => __($data['role'])]));
    }

    public function update(Request $request, Organization $organization, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(Role::class)->only(Role::assignable())],
        ]);

        $newRole = Role::from($data['role']);

        if ($newRole === Role::Viewer) {
            PlanLimits::for($organization)->ensureAllows('viewers', 'role');
        }

        $oldRole = $user->roleIn($organization);
        $this->ensureNotOwner($oldRole);

        if (! $newRole->canManage()) {
            $this->ensureNotLastManager($organization, $oldRole);
        }

        if ($oldRole !== $newRole) {
            $organization->users()->updateExistingPivot($user->getKey(), ['role' => $newRole->value]);
            Audit::record($organization, 'member.role_changed', $user, ['role' => [$oldRole?->value, $newRole->value]], $user->email);
        }

        return back()->with('status', __(':name is now :role.', ['name' => $user->name, 'role' => __($newRole->value)]));
    }

    public function destroy(Request $request, Organization $organization, User $user): RedirectResponse
    {
        $oldRole = $user->roleIn($organization);
        $this->ensureNotOwner($oldRole);
        $this->ensureNotLastManager($organization, $oldRole);

        $organization->users()->detach($user->getKey());
        Audit::record($organization, $user->is($request->user()) ? 'member.left' : 'member.removed', $user, ['role' => $oldRole?->value], $user->email);

        // An admin who removes themselves can no longer open this organization.
        if ($user->is($request->user())) {
            return redirect()->route('organizations.index')->with('status', __('You left :organization.', ['organization' => $organization->name]));
        }

        return back()->with('status', __(':name removed.', ['name' => $user->name]));
    }

    /**
     * Nobody has registered with this email yet. With invitations switched on,
     * create (or renew) an invitation and email its link; otherwise keep the
     * original behaviour and ask the admin to have them register first.
     */
    private function invite(Request $request, Organization $organization, InvitationMailer $mailer, string $email, Role $role): RedirectResponse
    {
        if (! InvitationMailer::enabled()) {
            throw ValidationException::withMessages([
                'email' => __('No account uses that email. Ask them to register first.'),
            ]);
        }

        // The token is shown once, in the link. Only its hash is stored.
        $token = Str::random(48);

        $invitation = $organization->invitations()->updateOrCreate(
            ['email' => $email],
            [
                'role' => $role->value,
                'token_hash' => Invitation::hashToken($token),
                'invited_by' => $request->user()->getKey(),
                'expires_at' => now()->addDays(7),
            ],
        );

        Audit::record($organization, 'invitation.sent', null, ['role' => $role->value], $email);

        $acceptUrl = route('invitations.show', $token);

        if ($mailer->send($invitation, $acceptUrl)) {
            return back()->with('status', __('Invitation sent to :email. The link is valid for 7 days.', ['email' => $email]));
        }

        // The invitation still exists; the admin can pass the link on themselves.
        return back()
            ->with('status', __('The invitation was created but the email could not be sent. Send :email this link yourself (valid for 7 days):', ['email' => $email]))
            ->with('invitation_link', $acceptUrl);
    }

    /** The owner's role changes only through a transfer of ownership. */
    private function ensureNotOwner(?Role $role): void
    {
        if ($role === Role::Owner) {
            throw ValidationException::withMessages([
                'member' => __('The owner cannot be changed or removed. Transfer ownership first.'),
            ]);
        }
    }

    /** An organization must always keep at least one person who can manage it. */
    private function ensureNotLastManager(Organization $organization, ?Role $role): void
    {
        if ($role?->canManage() && $organization->managerCount() === 1) {
            throw ValidationException::withMessages([
                'member' => __('An organization needs at least one admin. Make someone else an admin first.'),
            ]);
        }
    }
}
