<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uses the language the visitor picked (kept in the session), if it is one we support. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->hasSession() ? $request->session()->get('locale') : null;

        if (is_string($locale) && array_key_exists($locale, config('tracker.locales'))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
