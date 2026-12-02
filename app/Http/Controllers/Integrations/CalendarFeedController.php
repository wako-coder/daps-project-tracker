<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Billing\PlanLimits;
use App\Support\Integrations\CalendarFeed;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Serves the calendar feeds to calendar apps (no login: the token in the URL
 * is the key), and lets managers make or stop a project's feed link.
 */
class CalendarFeedController extends Controller
{
    public function person(string $token): Response
    {
        $user = User::where('calendar_token_hash', hash('sha256', $token))->first();
        abort_if($user === null, 404);

        return $this->ics(CalendarFeed::forPerson($user));
    }

    public function project(string $token): Response
    {
        // Found across organizations by its token alone, then read inside its own organization.
        $found = Tenant::bypass(fn () => Project::where('calendar_token_hash', hash('sha256', $token))->first(['id', 'organization_id']));
        abort_if($found === null, 404);

        return Tenant::run($found->organization_id, function () use ($found) {
            $project = Project::with('organization')->whereNull('archived_at')->findOrFail($found->id);
            abort_unless(PlanLimits::for($project->organization)->allows('connections') && ! $project->organization->isSuspended(), 404);

            return $this->ics(CalendarFeed::forProject($project));
        });
    }

    public function reset(Organization $organization, Project $project): RedirectResponse
    {
        CalendarFeed::reset($project);

        return back()->with('status', __('A new calendar link was made for this project. The old one no longer works.'));
    }

    public function stop(Organization $organization, Project $project): RedirectResponse
    {
        $project->forceFill(['calendar_token' => null, 'calendar_token_hash' => null])->save();

        return back()->with('status', __('The project calendar link was turned off.'));
    }

    private function ics(string $body): Response
    {
        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="tasks.ics"',
            'Cache-Control' => 'private, max-age=900',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
