<?php

namespace App\Http\Controllers\Account;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    /**
     * Delete the signed-in user's own account. Work they did stays with its
     * organization (tasks, comments, expenses keep existing, without their
     * name); their memberships, sessions and notifications are removed.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('deleteAccount', ['password' => ['required', 'current_password']]);

        $user = $request->user();

        // Memberships are readable by their own user, so this needs no tenant.
        $memberships = DB::table('organization_user')->where('user_id', $user->getKey())->get(['organization_id', 'role']);

        $owned = Organization::whereIn('id', $memberships->where('role', Role::Owner->value)->pluck('organization_id'))->pluck('name');

        if ($owned->isNotEmpty()) {
            throw ValidationException::withMessages([
                'password' => __('You own :organizations. Transfer ownership or delete the organization first.', ['organizations' => $owned->implode(', ')]),
            ])->errorBag('deleteAccount');
        }

        // Sign out first: signing out saves the user's row once more, which
        // would put a just-deleted account straight back.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        DB::transaction(function () use ($user, $memberships) {
            // Each organization's log records that the person left.
            foreach ($memberships as $membership) {
                Tenant::run((int) $membership->organization_id, function () use ($user, $membership) {
                    Audit::record((int) $membership->organization_id, 'member.account_deleted', null, ['role' => $membership->role], $user->email);
                    DB::table('organization_user')->where('organization_id', $membership->organization_id)->where('user_id', $user->getKey())->delete();
                });
            }

            DB::table('sessions')->where('user_id', $user->getKey())->delete();
            $user->notifications()->delete();
            $user->delete();
        });

        return redirect('/login')->with('status', __('Your account has been deleted.'));
    }
}
