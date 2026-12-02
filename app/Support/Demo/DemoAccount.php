<?php

namespace App\Support\Demo;

use App\Models\Organization;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The public demo: anyone can open it from the log-in page and look around a
 * filled-in company without signing up. Everyone shares the same account, so:
 *
 *  - its company is rebuilt once it is a day old, so what visitors change does not pile up;
 *  - its people have addresses under the reserved .invalid domain, and no
 *    email to such an address is ever sent (AppServiceProvider);
 *  - actions that reach outside the app or change the account are refused
 *    (App\Http\Middleware\LimitDemo).
 *
 * Off unless DEMO_ENABLED is set (config tracker.demo).
 */
final class DemoAccount
{
    public const DOMAIN = 'demo.invalid';

    public const ORGANIZATION = 'Abay Construction (demo)';

    private const MAX_AGE_HOURS = 24;

    public static function enabled(): bool
    {
        return (bool) config('tracker.demo');
    }

    public static function isDemo(?User $user): bool
    {
        return $user !== null && str_ends_with(strtolower($user->email), '@'.self::DOMAIN);
    }

    /** The demo's owner, with a company that is less than a day old. */
    public static function owner(): User
    {
        // One rebuild at a time, even if two visitors arrive together.
        return Cache::lock('demo-account', 30)->block(20, fn () => Tenant::bypass(function () {
            $owner = self::person('Selam Tesfaye', 'selam');
            $engineer = self::person('Dawit Bekele', 'dawit');
            $foreman = self::person('Chaltu Abdi', 'chaltu');

            $company = $owner->organizations()->where('name', self::ORGANIZATION)->first();

            if ($company === null || $company->created_at->lt(now()->subHours(self::MAX_AGE_HOURS))) {
                $company?->delete();
                $company = SampleCompany::build($owner, $engineer, $foreman, self::ORGANIZATION);
            }

            $owner->forceFill(['default_organization_id' => $company->id])->save();

            return $owner;
        }));
    }

    /** A demo person; the password is random and never used (the demo is entered by the button). */
    private static function person(string $name, string $mailbox): User
    {
        return User::firstWhere('email', $mailbox.'@'.self::DOMAIN) ?? User::forceCreate([
            'name' => $name,
            'email' => $mailbox.'@'.self::DOMAIN,
            'password' => Str::random(40),
            'email_verified_at' => now(),
            'tour_completed_at' => now(),
        ]);
    }

    /** The demo company, if it exists. */
    public static function company(): ?Organization
    {
        return Tenant::bypass(fn () => Organization::where('name', self::ORGANIZATION)->first());
    }
}
