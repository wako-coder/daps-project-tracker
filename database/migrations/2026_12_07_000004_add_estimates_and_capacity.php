<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** How long a task should take, and how many hours a week each member has, for the workload view. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('estimate_minutes')->nullable();
        });
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_estimate_check CHECK (estimate_minutes IS NULL OR estimate_minutes BETWEEN 1 AND 60000)');

        Schema::table('organization_user', function (Blueprint $table) {
            $table->unsignedInteger('weekly_capacity_minutes')->default(40 * 60);
        });
        DB::statement('ALTER TABLE organization_user ADD CONSTRAINT organization_user_capacity_check CHECK (weekly_capacity_minutes BETWEEN 0 AND 10080)');
    }

    public function down(): void
    {
        Schema::table('organization_user', fn (Blueprint $table) => $table->dropColumn('weekly_capacity_minutes'));
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('estimate_minutes'));
    }
};
