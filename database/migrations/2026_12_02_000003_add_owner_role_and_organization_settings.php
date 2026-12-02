<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Four roles (owner, admin, member, viewer) with exactly one owner per
 * organization, and the organization's own settings.
 *
 * Existing organizations: the admin who has been a member longest becomes the owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique();
            $table->char('currency', 3)->default('ETB');
            $table->string('timezone', 64)->default('Africa/Addis_Ababa');
            $table->string('locale', 5)->nullable();
            $table->string('logo_path')->nullable();
            $table->softDeletes();
        });

        DB::statement("UPDATE organizations SET slug = trim(both '-' from lower(regexp_replace(name, '[^a-zA-Z0-9]+', '-', 'g'))) || '-' || id");

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('slug')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE organization_user DROP CONSTRAINT organization_user_role_check');
        DB::statement("ALTER TABLE organization_user ADD CONSTRAINT organization_user_role_check CHECK (role IN ('owner', 'admin', 'member', 'viewer'))");

        DB::statement("
            UPDATE organization_user SET role = 'owner'
            WHERE id IN (
                SELECT DISTINCT ON (organization_id) id FROM organization_user
                WHERE role = 'admin' ORDER BY organization_id, created_at, id
            )
        ");

        // The database itself refuses a second owner.
        DB::statement("CREATE UNIQUE INDEX organization_user_one_owner ON organization_user (organization_id) WHERE role = 'owner'");

        DB::statement('ALTER TABLE invitations DROP CONSTRAINT invitations_role_check');
        DB::statement("ALTER TABLE invitations ADD CONSTRAINT invitations_role_check CHECK (role IN ('admin', 'member', 'viewer'))");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX organization_user_one_owner');
        DB::statement("UPDATE organization_user SET role = 'admin' WHERE role = 'owner'");
        DB::statement("UPDATE organization_user SET role = 'member' WHERE role = 'viewer'");
        DB::statement('ALTER TABLE organization_user DROP CONSTRAINT organization_user_role_check');
        DB::statement("ALTER TABLE organization_user ADD CONSTRAINT organization_user_role_check CHECK (role IN ('admin', 'member'))");

        DB::statement("UPDATE invitations SET role = 'member' WHERE role = 'viewer'");
        DB::statement('ALTER TABLE invitations DROP CONSTRAINT invitations_role_check');
        DB::statement("ALTER TABLE invitations ADD CONSTRAINT invitations_role_check CHECK (role IN ('admin', 'member'))");

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['slug', 'currency', 'timezone', 'locale', 'logo_path']);
        });
    }
};
