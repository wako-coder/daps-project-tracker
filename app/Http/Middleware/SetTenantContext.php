<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the database who this request is for, before any model is loaded.
 *
 * Runs on every web request, ahead of route model binding:
 *  - the signed-in user's id is always set;
 *  - the organization from the URL is set only if that user has a membership
 *    row for it. For anyone else no organization is set, so PostgreSQL returns
 *    no tenant rows at all and the request ends in a 404.
 *
 * The previous context is put back afterwards.
 */
class SetTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->user()?->getKey();
        $organizationId = $this->organizationFor($request, $userId);

        return Tenant::scoped($organizationId, $userId, fn () => $next($request));
    }

    private function organizationFor(Request $request, ?int $userId): ?int
    {
        // Still the raw URL segment here; route patterns guarantee it is digits.
        $organizationId = $request->route()?->originalParameter('organization');

        if ($userId === null || ! is_string($organizationId) || ! ctype_digit($organizationId)) {
            return null;
        }

        // Memberships are readable by their own user, so this lookup needs only the user id.
        return Tenant::scoped(null, $userId, fn () => DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->exists()) ? (int) $organizationId : null;
    }
}
