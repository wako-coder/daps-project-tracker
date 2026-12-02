<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Payment;
use App\Support\Audit;
use App\Support\Billing\Billing;
use App\Support\Billing\PlanLimits;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pages for the service's own staff (see EnsurePlatformAdmin).
 *
 * This is the one deliberate place where code looks across every
 * organization. Reading uses Tenant::bypass(); every change is made inside
 * the organization concerned with Tenant::run() and written to that
 * organization's own audit log, so its owner can see what staff did.
 */
class PlatformController extends Controller
{
    public function organizations(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        $organizations = Tenant::bypass(function () use ($search) {
            $page = Organization::withTrashed()
                ->when($search !== '', fn ($query) => $query->where('name', 'ilike', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
                ->withCount(['users', 'projects'])
                ->orderByDesc('id')
                ->paginate(25)->withQueryString();

            $ids = $page->pluck('id');
            $owners = DB::table('organization_user')->join('users', 'users.id', '=', 'organization_user.user_id')
                ->whereIn('organization_id', $ids)->where('role', 'owner')->pluck('users.email', 'organization_id');
            $storage = DB::table('attachments')->whereIn('organization_id', $ids)->groupBy('organization_id')
                ->selectRaw('organization_id, sum(size_bytes) as bytes')->pluck('bytes', 'organization_id');
            $lastActive = DB::table('audit_events')->whereIn('organization_id', $ids)->groupBy('organization_id')
                ->selectRaw('organization_id, max(created_at) as at')->pluck('at', 'organization_id');

            foreach ($page as $organization) {
                $limits = PlanLimits::for($organization);
                $organization->setAttribute('owner_email', $owners[$organization->id] ?? null);
                $organization->setAttribute('storage_bytes', (int) ($storage[$organization->id] ?? 0));
                $organization->setAttribute('last_active_at', $lastActive[$organization->id] ?? null);
                $organization->setAttribute('plan_name', $limits->name());
                $organization->setAttribute('plan_state', $limits->state());
            }

            return $page;
        });

        return view('platform.organizations', ['organizations' => $organizations, 'search' => $search]);
    }

    public function payments(): View
    {
        $payments = Tenant::bypass(fn () => Payment::with(['organization', 'requester'])
            ->orderByRaw("case status when 'pending' then 0 else 1 end")->orderByDesc('id')
            ->paginate(25));

        return view('platform.payments', ['payments' => $payments]);
    }

    /** The bank transfer has arrived: start the plan. */
    public function confirmPayment(Request $request, int $paymentId): RedirectResponse
    {
        // Found across organizations by its id; everything after that happens inside its own organization.
        $payment = Tenant::bypass(fn () => Payment::findOrFail($paymentId));

        Tenant::run($payment->organization_id, fn () => Billing::confirm($payment, $request->user()));

        return back()->with('status', __('Payment :reference confirmed.', ['reference' => $payment->provider_reference]));
    }

    public function suspend(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        Tenant::run($organization, function () use ($organization, $data) {
            $organization->forceFill(['suspended_at' => now()])->save();
            Audit::record($organization, 'organization.suspended', $organization, ['reason' => $data['reason'], 'by' => 'service staff'], $organization->name);
        });

        return back()->with('status', __(':organization suspended.', ['organization' => $organization->name]));
    }

    public function restore(Organization $organization): RedirectResponse
    {
        Tenant::run($organization, function () use ($organization) {
            $organization->forceFill(['suspended_at' => null])->save();
            Audit::record($organization, 'organization.restored', $organization, ['by' => 'service staff'], $organization->name);
        });

        return back()->with('status', __(':organization restored.', ['organization' => $organization->name]));
    }
}
