<?php

namespace App\Http\Middleware;

use App\Support\Billing\Chapa;
use App\Support\Demo\DemoAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In the shared demo account, refuse what reaches outside the app (invitations,
 * payments, single sign-on, API tokens and webhooks, Telegram) or changes the
 * account itself (password, email, two-factor, deleting). Everything else,
 * projects, tasks, budgets, expenses, can be tried: the demo company is rebuilt
 * every day (App\Support\Demo\DemoAccount).
 *
 * Paying with Chapa is the one exception while Chapa is in test mode: no real
 * money can move then, and the demo can show the whole payment.
 */
class LimitDemo
{
    private const REFUSED = [
        'account.destroy', 'billing.*', 'members.*', 'invitations.*', 'guests.store', 'guests.update',
        'organizations.destroy', 'organizations.transfer', 'organizations.settings.update',
        'integrations.*', 'sso.*', 'profile.*', 'user-profile-information.update', 'user-password.update',
        'two-factor.*', 'password.confirm', 'intake.store', 'intake.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $testPayment = $request->routeIs('billing.chapa.start') && Chapa::testMode();

        if (! $request->isMethodSafe() && DemoAccount::isDemo($request->user()) && $request->routeIs(...self::REFUSED) && ! $testPayment) {
            return $request->expectsJson()
                ? response()->json(['message' => __('This is not available in the demo.')], 403)
                : back()->withErrors(['demo' => __('This is not available in the demo.')]);
        }

        return $next($request);
    }
}
