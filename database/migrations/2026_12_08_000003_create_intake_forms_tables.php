<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Public forms that create a task in a project: a client request, a defect report. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intake_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->string('title', 150);
            $table->string('intro', 1000)->nullable();
            // The public address is /f/{token}. Not a secret: anyone given the link may fill in the form.
            $table->string('token', 32)->unique();
            // Ids of the project's custom fields the form asks for.
            $table->jsonb('field_ids')->nullable();
            $table->boolean('ask_contact')->default(true);
            $table->string('priority', 10)->default('medium');
            $table->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('default_label_id')->nullable()->constrained('labels')->nullOnDelete();
            $table->string('confirmation', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE intake_forms ADD CONSTRAINT intake_forms_priority_check CHECK (priority IN ('low', 'medium', 'high'))");

        Schema::create('intake_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreignId('intake_form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('submitter_name', 150)->nullable();
            $table->string('submitter_email')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->index(['intake_form_id', 'created_at']);
        });

        TenantSchema::protect('intake_forms');
        TenantSchema::protect('intake_submissions');
    }

    public function down(): void
    {
        Schema::dropIfExists('intake_submissions');
        Schema::dropIfExists('intake_forms');
    }
};
