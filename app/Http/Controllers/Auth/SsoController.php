<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Auth\SingleSignOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** Signing in through the company's identity provider: ask for the work email, go there, come back. */
class SsoController extends Controller
{
    public function show(): View
    {
        return view('sso.start');
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $connection = SingleSignOn::connectionFor($data['email']);

        if ($connection === null) {
            throw ValidationException::withMessages(['email' => __('Single sign-on is not set up for this email address. Sign in with your password instead.')]);
        }

        try {
            $start = SingleSignOn::start($connection, $data['email'], route('sso.callback'));
        } catch (Throwable $e) {
            Log::warning('SSO could not start.', ['organization_id' => $connection->organization_id, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['email' => __('Your company\'s sign-in service could not be reached. Please try again later.')]);
        }

        $request->session()->put('sso', $start['state']);

        return redirect()->away($start['url']);
    }

    public function callback(Request $request): RedirectResponse
    {
        $saved = $request->session()->pull('sso');

        if (! is_array($saved) || $request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('sso.show')->withErrors(['email' => __('The sign-in was cancelled or did not finish. Please try again.')]);
        }

        try {
            $user = SingleSignOn::finish($saved, (string) $request->query('state'), (string) $request->query('code'), route('sso.callback'));
        } catch (Throwable $e) {
            Log::warning('SSO sign-in refused.', ['organization_id' => $saved['organization_id'] ?? null, 'error' => $e->getMessage()]);

            return redirect()->route('sso.show')->withErrors(['email' => $e instanceof \RuntimeException ? $e->getMessage() : __('The sign-in could not be checked. Please try again.')]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('organizations.show', $saved['organization_id']));
    }
}
