<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Demo\DemoAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** "Try the demo": signs the visitor in to the shared demo account (App\Support\Demo\DemoAccount). */
class DemoController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(DemoAccount::enabled(), 404);

        $owner = DemoAccount::owner();

        Auth::login($owner);
        $request->session()->regenerate();

        return redirect()->route('dashboard.show', $owner->default_organization_id)
            ->with('status', __('This is a demo company. Look around and change anything; it is reset every day.'));
    }
}
