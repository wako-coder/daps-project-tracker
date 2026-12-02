<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Uploaded task lists (CSV) on their way into a project. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_name');
            $table->string('path');
            // Column number => what it holds, e.g. {"0": "title", "3": "field:12"}.
            $table->jsonb('mapping')->nullable();
            $table->string('date_order', 3)->default('dmy');
            $table->string('status', 10)->default('mapping');
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('created_tasks')->default(0);
            // Notes for the person: people not found, labels made, or why it failed.
            $table->jsonb('result')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE task_imports ADD CONSTRAINT task_imports_status_check CHECK (status IN ('mapping', 'queued', 'running', 'done', 'failed'))");
        DB::statement("ALTER TABLE task_imports ADD CONSTRAINT task_imports_date_order_check CHECK (date_order IN ('dmy', 'mdy'))");

        TenantSchema::protect('task_imports');
    }

    public function down(): void
    {
        Schema::dropIfExists('task_imports');
    }
};
