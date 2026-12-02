<?php

namespace App\Support\Projects;

use App\Models\GuestInvitation;
use App\Models\Project;
use App\Models\ProjectGuest;
use App\Models\User;
use App\Notifications\GuestInvited;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Guests: people outside the organization who follow chosen projects.
 *
 * A guest is not a member. They reach only the shared pages (/shared/...),
 * which show a project's tasks, milestones, files and comments, and never
 * its money. Every shared page finds the guest's link to the project first
 * and then reads inside that one organization; any other id is a 404.
 */
class GuestAccess
{
    public const INVITATION_DAYS = 14;

    /** Invite someone to follow the project; returns the link to accept. */
    public static function invite(Project $project, string $email, bool $canComment, User $by): string
    {
        $email = Str::lower(trim($email));
        $token = Str::random(48);

        DB::transaction(function () use ($project, $email, $canComment, $by, $token) {
            GuestInvitation::where('project_id', $project->id)->where('email', $email)->delete();

            $invitation = new GuestInvitation(['email' => $email, 'can_comment' => $canComment]);
            $invitation->forceFill([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'token_hash' => hash('sha256', $token),
                'invited_by' => $by->id,
                'expires_at' => now()->addDays(self::INVITATION_DAYS),
            ])->save();

            Audit::record($project->organization_id, 'guest.invited', $project, ['email' => $email, 'can_comment' => $canComment], $project->name, $project->id);
        });

        $url = route('shared.invitations.show', $token);
        rescue(fn () => Notification::route('mail', $email)->notify(new GuestInvited($project->name, $project->organization->name, $by->name, $url)));

        return $url;
    }

    /** The open invitation with this token, if it is for this person's email. */
    public static function invitation(string $token, User $user): ?GuestInvitation
    {
        $invitation = Tenant::bypass(fn () => GuestInvitation::with('project.organization')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first());

        return $invitation !== null && $invitation->email === Str::lower($user->email) ? $invitation : null;
    }

    public static function accept(GuestInvitation $invitation, User $user): void
    {
        Tenant::run($invitation->organization_id, fn () => DB::transaction(function () use ($invitation, $user) {
            // A member of the organization sees the project already.
            if ($user->roleIn($invitation->project->organization) === null) {
                $guest = ProjectGuest::firstOrNew(['project_id' => $invitation->project_id, 'user_id' => $user->id]);
                $guest->forceFill([
                    'organization_id' => $invitation->organization_id,
                    'project_id' => $invitation->project_id,
                    'user_id' => $user->id,
                    'can_comment' => $invitation->can_comment,
                    'invited_by' => $invitation->invited_by,
                ])->save();

                Audit::record($invitation->organization_id, 'guest.added', $user, ['project' => $invitation->project->name], $user->email, $invitation->project_id);
            }

            $invitation->delete();
        }));
    }

    /** The projects shared with this person, across organizations. @return Collection<int, ProjectGuest> */
    public static function projectsOf(User $user): Collection
    {
        return Tenant::bypass(fn () => ProjectGuest::with(['project' => fn ($q) => $q->whereNull('archived_at'), 'project.organization'])
            ->where('user_id', $user->id)->get()
            ->filter(fn (ProjectGuest $guest) => $guest->project !== null && ! $guest->project->organization->isSuspended()
                && PlanLimits::for($guest->project->organization)->allows('guests'))
            ->values());
    }

    /** Whether anything is shared with this person (for the menu). Their own rows only. */
    public static function isGuest(User $user): bool
    {
        return Tenant::bypass(fn () => ProjectGuest::where('user_id', $user->id)->exists());
    }

    /** This person's link to the project, or a 404. */
    public static function find(User $user, int $projectId): ProjectGuest
    {
        $guest = self::projectsOf($user)->firstWhere('project_id', $projectId);
        abort_if($guest === null, 404);

        return $guest;
    }
}
