<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Short handle shown in task numbers, e.g. "BOR" in "BOR-12".
            $table->string('code', 10)->nullable();
            $table->string('status', 20)->default('active');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_name')->nullable();
            $table->timestamp('archived_at')->nullable();
            // The number the project's next task will get.
            $table->unsignedInteger('next_task_number')->default(1);
        });

        // Existing projects: up to three letters of the name, plus the id to keep it unique.
        DB::statement("UPDATE projects SET code = coalesce(nullif(upper(left(regexp_replace(name, '[^a-zA-Z]', '', 'g'), 3)), ''), 'PRJ') || id");

        Schema::table('projects', function (Blueprint $table) {
            $table->string('code', 10)->nullable(false)->change();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
        });

        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_status_check CHECK (status IN ('planning', 'active', 'on_hold', 'completed', 'archived'))");
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_dates_check CHECK (end_date IS NULL OR start_date IS NULL OR end_date >= start_date)');

        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_id');
            $table->string('name');
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['project_id', 'position']);
        });

        TenantSchema::protect('milestones');
    }

    public function down(): void
    {
        Schema::dropIfExists('milestones');

        DB::statement('ALTER TABLE projects DROP CONSTRAINT projects_status_check');
        DB::statement('ALTER TABLE projects DROP CONSTRAINT projects_dates_check');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'code']);
            $table->dropIndex(['organization_id', 'status']);
            $table->dropConstrainedForeignId('manager_id');
            $table->dropColumn(['code', 'status', 'start_date', 'end_date', 'client_name', 'archived_at', 'next_task_number']);
        });
    }
};
