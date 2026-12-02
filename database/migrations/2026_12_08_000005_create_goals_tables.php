<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the organization wants to reach in a period, the projects that serve it, and check-ins on progress. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('title', 200);
            $table->string('description', 2000)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            // projects: progress is the share of done tasks in the linked projects.
            // number: progress is current / target, in the goal's unit.
            $table->string('measure', 10)->default('projects');
            $table->string('unit', 30)->nullable();
            $table->bigInteger('target')->default(100);
            $table->bigInteger('current')->default(0);
            $table->string('status', 10)->default('on_track');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->unique(['id', 'organization_id']);
            $table->index(['organization_id', 'period_end']);
        });
        DB::statement("ALTER TABLE goals ADD CONSTRAINT goals_measure_check CHECK (measure IN ('projects', 'number'))");
        DB::statement("ALTER TABLE goals ADD CONSTRAINT goals_status_check CHECK (status IN ('on_track', 'at_risk', 'off_track', 'done'))");
        DB::statement('ALTER TABLE goals ADD CONSTRAINT goals_period_check CHECK (period_end >= period_start)');

        Schema::create('goal_project', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('goal_id');
            $table->unsignedBigInteger('project_id');

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['goal_id', 'organization_id'])->references(['id', 'organization_id'])->on('goals')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->unique(['goal_id', 'project_id']);
        });

        Schema::create('goal_updates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('goal_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('value')->nullable();
            $table->string('status', 10);
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['goal_id', 'organization_id'])->references(['id', 'organization_id'])->on('goals')->cascadeOnDelete();
        });

        TenantSchema::protect('goals');
        TenantSchema::protect('goal_project');
        TenantSchema::protect('goal_updates');
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_updates');
        Schema::dropIfExists('goal_project');
        Schema::dropIfExists('goals');
    }
};
