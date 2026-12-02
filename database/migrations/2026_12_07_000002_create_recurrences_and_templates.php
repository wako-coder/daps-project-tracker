<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tasks that repeat, and projects saved as templates for new ones. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_recurrences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            // The task each occurrence is copied from.
            $table->foreignId('task_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('frequency', 10);
            $table->unsignedSmallInteger('interval')->default(1);
            // The due date of the next occurrence still to be made.
            $table->date('next_due_on');
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['active', 'next_due_on']);
        });
        DB::statement("ALTER TABLE task_recurrences ADD CONSTRAINT task_recurrences_frequency_check CHECK (frequency IN ('daily', 'weekly', 'monthly'))");
        DB::statement('ALTER TABLE task_recurrences ADD CONSTRAINT task_recurrences_interval_check CHECK (interval BETWEEN 1 AND 12)');

        Schema::table('tasks', function (Blueprint $table) {
            // The repeat that made this task. One task per repeat and due date, so a rerun makes no doubles.
            $table->foreignId('recurrence_id')->nullable()->constrained('task_recurrences')->nullOnDelete();
            $table->unique(['recurrence_id', 'due_date']);
        });

        Schema::create('project_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            // Milestones, tasks, labels, budget lines, fields and automations, with dates as days from the start.
            $table->jsonb('payload');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });

        TenantSchema::protect('task_recurrences');
        TenantSchema::protect('project_templates');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_templates');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['recurrence_id', 'due_date']);
            $table->dropConstrainedForeignId('recurrence_id');
        });
        Schema::dropIfExists('task_recurrences');
    }
};
