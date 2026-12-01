<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Row-level security for tenant tables. Call protect() in the migration that
 * creates any table with an organization_id column; a test fails if one is missed.
 *
 * With the policy in place PostgreSQL itself hides and refuses rows of other
 * organizations, whatever query the application sends.
 */
final class TenantSchema
{
    private const ORGANIZATION = "organization_id = nullif(current_setting('app.organization_id', true), '')::bigint";

    private const OWN_ROW = "user_id = nullif(current_setting('app.user_id', true), '')::bigint";

    private const BYPASS = "current_setting('app.tenant_bypass', true) = 'on'";

    /**
     * @param  bool  $ownRows  also allow rows whose user_id is the signed-in user
     *                         (memberships: a user must be able to list their own).
     */
    public static function protect(string $table, bool $ownRows = false): void
    {
        $rule = self::ORGANIZATION.($ownRows ? ' OR '.self::OWN_ROW : '').' OR '.self::BYPASS;

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        // FORCE applies the policy to the table's owner too.
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
        DB::statement("CREATE POLICY tenant_isolation ON {$table} USING ({$rule}) WITH CHECK ({$rule})");
    }

    public static function unprotect(string $table): void
    {
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
        DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
    }
}
