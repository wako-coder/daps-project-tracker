<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The signed-in user's own account page. The forms on it post to Fortify's
 * endpoints (profile, password, two-factor); only the session list is handled here.
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('profile.show', [
            'user' => $request->user(),
            'sessions' => $this->sessions($request),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    /** Sign out every other browser and device. Asks for the password again. */
    public function logoutOtherSessions(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('logoutOtherSessions', [
            'password' => ['required', 'current_password'],
        ]);

        Auth::logoutOtherDevices($data['password']);

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $request->user()->getKey())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return back()->with('status', __('Signed out everywhere else.'));
    }

    /** @return list<object{current: bool, ip: ?string, agent: string, last_active: string}> */
    private function sessions(Request $request): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->getKey())
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn (object $session) => (object) [
                'current' => $session->id === $request->session()->getId(),
                'ip' => $session->ip_address,
                'agent' => (string) $session->user_agent,
                'last_active' => now()->setTimestamp($session->last_activity)->diffForHumans(),
            ])
            ->all();
    }
}
