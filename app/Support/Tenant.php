<?php

namespace App\Support;

use App\Models\Organization;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The tenant the current code is working for.
 *
 * It is held in two places that always change together:
 *  - here, where the model scope (TenantScope) reads it, and
 *  - in the PostgreSQL session, where the row-level security policies read it.
 *
 * Three states:
 *  - an organization is set: only that organization's rows are visible;
 *  - nothing is set (the default for a request): no tenant rows are visible;
 *  - bypass: every row is visible. Only for code that legitimately works across
 *    organizations: migrations, seeders, and a few named places such as looking
 *    up an invitation by its token. Search for "Tenant::bypass" to audit them.
 */
final class Tenant
{
    private static ?int $organizationId = null;

    private static ?int $userId = null;

    private static bool $bypass = false;

    public static function id(): ?int
    {
        return self::$organizationId;
    }

    public static function bypassing(): bool
    {
        return self::$bypass;
    }

    /** Set the context for the rest of the request (or until it is changed). */
    public static function set(Organization|int|null $organization, ?int $userId = null, bool $bypass = false): void
    {
        self::$organizationId = $organization instanceof Organization ? $organization->getKey() : $organization;
        self::$userId = $userId;
        self::$bypass = $bypass;

        self::apply();
    }

    public static function clear(): void
    {
        self::set(null);
    }

    public static function enableBypass(): void
    {
        self::set(null, self::$userId, bypass: true);
    }

    /** Run the callback for one organization, then put the previous context back. */
    public static function run(Organization|int $organization, Closure $callback): mixed
    {
        return self::swap(fn () => self::set($organization, self::$userId), $callback);
    }

    /** Run the callback with every organization's rows visible, then put the previous context back. */
    public static function bypass(Closure $callback): mixed
    {
        return self::swap(fn () => self::set(null, self::$userId, bypass: true), $callback);
    }

    /** Run the callback under a given context, then put the previous context back. */
    public static function scoped(?int $organizationId, ?int $userId, Closure $callback): mixed
    {
        return self::swap(fn () => self::set($organizationId, $userId), $callback);
    }

    private static function swap(Closure $change, Closure $callback): mixed
    {
        [$organizationId, $userId, $bypass] = [self::$organizationId, self::$userId, self::$bypass];

        $change();

        try {
            return $callback();
        } finally {
            self::set($organizationId, $userId, $bypass);
        }
    }

    /** Copy the context into the database session, where the policies read it. */
    private static function apply(): void
    {
        DB::select(
            "select set_config('app.organization_id', ?, false), set_config('app.user_id', ?, false), set_config('app.tenant_bypass', ?, false)",
            [(string) (self::$organizationId ?? ''), (string) (self::$userId ?? ''), self::$bypass ? 'on' : 'off'],
        );
    }
}
