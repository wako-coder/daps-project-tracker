<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\Organization;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InvitationController extends Controller
{
    /**
     * The page an invitation link opens. Requires login (see routes/web.php);
     * a guest is sent to log in or register first and then returned here.
     */
    public function show(Request $request, string $token): View
    {
        $invitation = $this->invitationFor($request, $token);

        return view('invitations.show', [
            'invitation' => $invitation,
            'organization' => $invitation->organization,
            'token' => $token,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitationFor($request, $token);
        $organization = $invitation->organization;

        // Membership and removal of the invitation happen together or not at all.
        // The link was sent to this address, so opening it proves the address is theirs.
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->markEmailAsVerified();
        }

        // From here the invited person is acting inside that one organization.
        Tenant::run($organization, fn () => DB::transaction(function () use ($request, $invitation, $organization) {
            if ($request->user()->roleIn($organization) === null) {
                $organization->users()->attach($request->user(), ['role' => $invitation->role->value]);
            }

            Audit::record($organization, 'invitation.accepted', $request->user(), ['role' => $invitation->role->value], $request->user()->email);

            $invitation->delete();
        }));

        return redirect()
            ->route('organizations.show', $organization)
            ->with('status', __('You joined :organization.', ['organization' => $organization->name]));
    }

    /** Admin-only (see routes/web.php). $invitation is resolved through $organization->invitations(). */
    public function destroy(Organization $organization, Invitation $invitation): RedirectResponse
    {
        $invitation->delete();
        Audit::record($organization, 'invitation.revoked', null, ['role' => $invitation->role->value], $invitation->email);

        return back()->with('status', __('Invitation for :email revoked.', ['email' => $invitation->email]));
    }

    /**
     * An invitation is usable only with its secret token, before it expires,
     * and by the account whose email it was sent to. Anything else is a 404.
     */
    private function invitationFor(Request $request, string $token): Invitation
    {
        // The link is not under /orgs/{organization}: the token is what identifies
        // the invitation, so this one lookup has to search across organizations.
        $invitation = Tenant::bypass(fn () => Invitation::findByToken($token));

        abort_if($invitation === null, 404);
        abort_unless($invitation->email === $request->user()->email, 404);

        return $invitation;
    }
}
