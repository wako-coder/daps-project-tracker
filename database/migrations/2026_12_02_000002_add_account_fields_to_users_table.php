<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Null means "use the organization's or the site's default".
            $table->string('locale', 5)->nullable();
            $table->string('timezone', 64)->default('Africa/Addis_Ababa');
            $table->timestamp('last_login_at')->nullable();
            // Staff of the service itself; never set from a form.
            $table->boolean('is_platform_admin')->default(false);
        });

        // Accounts created before email verification existed keep working.
        DB::statement('UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locale', 'timezone', 'last_login_at', 'is_platform_admin']);
        });
    }
};
