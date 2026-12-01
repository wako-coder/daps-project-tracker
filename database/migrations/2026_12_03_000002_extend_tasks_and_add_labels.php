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
        Schema::table('tasks', function (Blueprint $table) {
            // Sequential within the project; shown with the project code as "BOR-12".
            $table->unsignedInteger('number')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('milestone_id')->nullable()->constrained()->nullOnDelete();
            // One level only: a subtask's parent is never itself a subtask (enforced in the model).
            $table->foreignId('parent_id')->nullable()->constrained('tasks')->cascadeOnDelete();
            // Order within a board column.
            $table->unsignedInteger('position')->default(0);
        });

        DB::statement('
            UPDATE tasks SET number = numbered.n, position = numbered.n
            FROM (SELECT id, row_number() OVER (PARTITION BY project_id ORDER BY id) AS n FROM tasks) numbered
            WHERE numbered.id = tasks.id
        ');
        DB::statement('UPDATE projects SET next_task_number = coalesce((SELECT max(number) FROM tasks WHERE tasks.project_id = projects.id), 0) + 1');
        DB::statement("UPDATE tasks SET completed_at = updated_at WHERE status = 'done'");

        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('number')->nullable(false)->change();
            $table->unique(['project_id', 'number']);
            $table->index(['project_id', 'status', 'position']);
            $table->index(['assignee_id', 'status']);
            $table->index(['organization_id', 'due_date']);
        });

        // Full-text search over title and description, kept up to date by PostgreSQL itself.
        DB::statement("ALTER TABLE tasks ADD COLUMN search tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(title, '') || ' ' || coalesce(description, ''))) STORED");
        DB::statement('CREATE INDEX tasks_search_index ON tasks USING GIN (search)');

        Schema::create('labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('color', 7)->default('#5d6878');
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('label_task', function (Blueprint $table) {
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            $table->primary(['label_id', 'task_id']);
        });

        TenantSchema::protect('labels');
        TenantSchema::protect('label_task');
    }

    public function down(): void
    {
        Schema::dropIfExists('label_task');
        Schema::dropIfExists('labels');

        DB::statement('DROP INDEX tasks_search_index');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'number']);
            $table->dropIndex(['project_id', 'status', 'position']);
            $table->dropIndex(['assignee_id', 'status']);
            $table->dropIndex(['organization_id', 'due_date']);
            $table->dropConstrainedForeignId('assignee_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('milestone_id');
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['search', 'number', 'description', 'start_date', 'due_date', 'completed_at', 'position']);
        });
    }
};
