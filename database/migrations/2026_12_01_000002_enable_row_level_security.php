<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;

/**
 * The database-level tenant boundary. From here on PostgreSQL refuses to return
 * or accept another organization's rows, even if application code has a bug.
 *
 * Memberships are also readable by their own user, so a user can list the
 * organizations they belong to before any one of them is selected.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::protect('projects');
        TenantSchema::protect('tasks');
        TenantSchema::protect('invitations');
        TenantSchema::protect('organization_user', ownRows: true);
    }

    public function down(): void
    {
        foreach (['projects', 'tasks', 'invitations', 'organization_user'] as $table) {
            TenantSchema::unprotect($table);
        }
    }
};
