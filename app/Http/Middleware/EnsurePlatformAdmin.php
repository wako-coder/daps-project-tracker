<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /admin, the pages for the service's own staff.
 *
 * Anyone who is not staff gets a 404, the same as for a page that does not
 * exist. Staff must have two-factor login switched on, because these pages
 * reach every organization.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->is_platform_admin, 404);

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.show')->withErrors(['two_factor' => __('Turn on two-factor login to open the service admin pages.')]);
        }

        return $next($request);
    }
}
