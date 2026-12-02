<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A project's "when this happens to a task, do that" rules. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            // See App\Support\Tasks\Automations::TRIGGERS and ::ACTIONS.
            $table->string('trigger', 30);
            $table->string('action', 20);
            // A user id, label id, priority or status, depending on the action.
            $table->string('action_value', 30);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('runs')->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['project_id', 'trigger']);
        });
        DB::statement("ALTER TABLE automations ADD CONSTRAINT automations_action_check CHECK (action IN ('assign', 'priority', 'status', 'label'))");

        TenantSchema::protect('automations');
    }

    public function down(): void
    {
        Schema::dropIfExists('automations');
    }
};
