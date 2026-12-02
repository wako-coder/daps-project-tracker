<?php

namespace App\Http\Controllers\Organizations;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Routes are limited to the owner and admins, or to the owner alone (see routes/web.php). */
class OrganizationSettingsController extends Controller
{
    public const CURRENCIES = ['ETB', 'USD', 'EUR', 'GBP', 'KES'];

    public function edit(Organization $organization): View
    {
        return view('organizations.settings', [
            'organization' => $organization,
            'currencies' => self::CURRENCIES,
            'timezones' => \DateTimeZone::listIdentifiers(),
            'others' => $organization->users()->wherePivot('role', '!=', Role::Owner->value)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', Rule::in(self::CURRENCIES)],
            'timezone' => ['required', 'timezone:all'],
            'locale' => ['nullable', Rule::in(array_keys(config('tracker.locales')))],
            // Expenses above this amount need a receipt before they can be submitted.
            'receipt_required_above' => ['sometimes', 'required', 'string', 'regex:'.Money::PATTERN],
        ], ['receipt_required_above.regex' => __('Enter the amount in birr, such as 1500 or 1500.50.')]);

        $receiptAbove = $data['receipt_required_above'] ?? null;
        unset($data['receipt_required_above']);

        DB::transaction(function () use ($organization, $data, $receiptAbove) {
            $organization->fill($data);

            if ($receiptAbove !== null) {
                $organization->receipt_required_above_santim = Money::toSantim($receiptAbove);
            }

            $changes = Audit::dirty($organization);
            $organization->save();

            if ($changes !== []) {
                Audit::record($organization, 'organization.updated', $organization, $changes, $organization->name);
            }
        });

        return back()->with('status', __('Settings saved.'));
    }

    /**
     * Hand the organization to another member. The row lock makes two
     * transfers started at the same moment run one after the other, and the
     * database's one-owner index refuses any state with two owners.
     */
    public function transferOwnership(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'password' => ['required', 'current_password'],
        ]);

        DB::transaction(function () use ($request, $organization, $data) {
            Organization::whereKey($organization->getKey())->lockForUpdate()->first();

            $newOwner = $organization->users()->whereKey($data['user_id'])->first();
            abort_if($newOwner === null || $newOwner->is($request->user()), 422);
            abort_unless($request->user()->roleIn($organization) === Role::Owner, 403);

            // Step down first: there is never a moment with two owners.
            $organization->users()->updateExistingPivot($request->user()->getKey(), ['role' => Role::Admin->value]);
            $organization->users()->updateExistingPivot($newOwner->getKey(), ['role' => Role::Owner->value]);

            Audit::record($organization, 'organization.ownership_transferred', $newOwner, ['from' => $request->user()->email, 'to' => $newOwner->email], $newOwner->email);
        });

        return redirect()->route('organizations.show', $organization)->with('status', __('Ownership transferred.'));
    }

    /** Hides the organization from everyone. Its data is kept for 30 days before it is erased. */
    public function destroy(Request $request, Organization $organization): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirm_name' => ['required', Rule::in([$organization->name])],
        ], ['confirm_name.in' => __('Type the organization\'s name exactly to confirm.')]);

        DB::transaction(function () use ($organization) {
            Audit::record($organization, 'organization.deleted', $organization, [], $organization->name);
            $organization->delete();
        });

        return redirect()->route('organizations.index')->with('status', __(':organization deleted.', ['organization' => $organization->name]));
    }
}
