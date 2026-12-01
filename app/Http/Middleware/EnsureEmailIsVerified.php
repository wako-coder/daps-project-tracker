<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\EnsureEmailIsVerified as BaseEnsureEmailIsVerified;

/**
 * The `verified` middleware. Email verification can be switched off for an
 * installation that cannot send email (REQUIRE_EMAIL_VERIFICATION=false);
 * otherwise an unverified user is sent to the "check your email" page.
 */
class EnsureEmailIsVerified extends BaseEnsureEmailIsVerified
{
    public function handle($request, \Closure $next, $redirectToRoute = null)
    {
        if (! config('tracker.require_email_verification')) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
