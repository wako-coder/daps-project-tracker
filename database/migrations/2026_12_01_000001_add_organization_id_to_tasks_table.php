<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every tenant table carries its own organization_id, so that row-level
 * security can be applied to it directly. Tasks only had project_id.
 *
 * Expand, backfill, contract: add the column as nullable, fill it from each
 * task's project, then require it. The composite foreign key makes the database
 * guarantee that a task's organization is always its project's organization.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unique(['id', 'organization_id']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_id')->nullable()->after('id');
        });

        DB::statement('UPDATE tasks SET organization_id = projects.organization_id FROM projects WHERE projects.id = tasks.project_id');

        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_id')->nullable(false)->change();
            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'], 'tasks_project_organization_foreign')
                ->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign('tasks_project_organization_foreign');
            $table->dropForeign(['organization_id']);
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn('organization_id');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['id', 'organization_id']);
        });
    }
};
