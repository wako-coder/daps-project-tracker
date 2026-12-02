<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\Billing\PlanLimits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A part of the product that the organization's plan must include, e.g.
 * ->middleware('plan:documents'). A page shows what the feature is and how
 * to get it; a change is sent back with the reason. Data already entered is
 * never removed when a plan lapses: it comes back with the plan.
 */
class EnsurePlanAllows
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $organization = $request->route('organization');

        if (! $organization instanceof Organization || PlanLimits::for($organization)->allows($feature)) {
            return $next($request);
        }

        $limits = PlanLimits::for($organization);

        if ($request->isMethodSafe()) {
            return response()->view('billing.upgrade', [
                'organization' => $organization,
                'feature' => PlanLimits::featureName($feature),
                'needs' => PlanLimits::cheapestWith($feature),
                'current' => $limits->name(),
            ], 403);
        }

        return back()->withErrors(['plan' => __(':feature is not part of the :plan plan. Upgrade the plan to use it.', ['feature' => PlanLimits::featureName($feature), 'plan' => $limits->name()])]);
    }
}
