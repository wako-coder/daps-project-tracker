<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Budgets by category, with a version kept for every change, and expenses
 * that go through approval. From here on a project's "spent" figure is the
 * total of its approved expenses, no longer the estimated cost of done tasks.
 */
return new class extends Migration
{
    public const DEFAULT_CATEGORIES = ['Labour', 'Materials', 'Equipment', 'Subcontractors', 'Transport', 'Permits and fees', 'Other'];

    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // An expense above this amount needs a receipt attached before it can be submitted.
            $table->bigInteger('receipt_required_above_santim')->default(1_000_00);
        });

        Schema::table('projects', function (Blueprint $table) {
            // The number of the project's current budget revision.
            $table->unsignedInteger('budget_version')->default(1);
        });

        Schema::create('budget_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('position')->default(0);
            // Archived categories keep their history but cannot be chosen for new entries.
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
            $table->unique(['id', 'organization_id']);
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('budget_category_id');
            $table->bigInteger('amount_santim');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->foreign(['budget_category_id', 'organization_id'])->references(['id', 'organization_id'])->on('budget_categories');
            $table->unique(['project_id', 'budget_category_id']);
        });
        DB::statement('ALTER TABLE budget_lines ADD CONSTRAINT budget_lines_amount_check CHECK (amount_santim >= 0)');

        Schema::create('budget_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            // 1 is the baseline; each change adds one.
            $table->unsignedInteger('version');
            $table->bigInteger('total_santim');
            // The budget lines as they stood: [{category_id, category, amount_santim}].
            $table->jsonb('lines');
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->unique(['project_id', 'version']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('budget_category_id');
            $table->bigInteger('amount_santim');
            $table->date('spent_on');
            $table->string('vendor')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            // A correction is a separate, already approved entry that adjusts this earlier expense.
            $table->foreignId('corrects_id')->nullable()->constrained('expenses');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->foreign(['budget_category_id', 'organization_id'])->references(['id', 'organization_id'])->on('budget_categories');
            $table->index(['project_id', 'status']);
            $table->index(['organization_id', 'spent_on']);
            $table->index(['organization_id', 'status']);
            $table->index('budget_category_id');
        });
        DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_status_check CHECK (status IN ('draft', 'submitted', 'approved', 'rejected', 'paid'))");
        // Only a correction may be negative, and nothing is ever zero.
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_check CHECK (amount_santim > 0 OR (corrects_id IS NOT NULL AND amount_santim < 0))');

        Schema::create('budget_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Percent of the budget spent: 80 or 100.
            $table->unsignedSmallInteger('threshold');
            // Sent once per budget revision; a revised budget can alert again.
            $table->unsignedInteger('budget_version');
            $table->timestamp('triggered_at');

            $table->unique(['project_id', 'threshold', 'budget_version']);
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('format', 10);
            $table->jsonb('params')->nullable();
            $table->string('status', 20)->default('queued');
            $table->string('disk', 20)->nullable();
            $table->string('path')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'user_id', 'created_at']);
        });
        DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_status_check CHECK (status IN ('queued', 'running', 'done', 'failed'))");

        foreach (['budget_categories', 'budget_lines', 'budget_revisions', 'expenses', 'budget_alerts', 'report_exports'] as $table) {
            TenantSchema::protect($table);
        }

        $this->backfill();
    }

    /** Existing organizations get the standard categories; existing projects get their whole budget under "Other" as revision 1. */
    private function backfill(): void
    {
        foreach (self::DEFAULT_CATEGORIES as $position => $name) {
            DB::statement('INSERT INTO budget_categories (organization_id, name, position, created_at, updated_at) SELECT id, ?, ?, now(), now() FROM organizations', [$name, $position]);
        }

        DB::statement("
            INSERT INTO budget_lines (organization_id, project_id, budget_category_id, amount_santim, created_at, updated_at)
            SELECT p.organization_id, p.id, c.id, p.budget_santim, now(), now()
            FROM projects p JOIN budget_categories c ON c.organization_id = p.organization_id AND c.name = 'Other'
            WHERE p.budget_santim > 0
        ");

        DB::statement("
            INSERT INTO budget_revisions (organization_id, project_id, version, total_santim, lines, reason, created_at, updated_at)
            SELECT p.organization_id, p.id, 1, p.budget_santim,
                   CASE WHEN p.budget_santim > 0
                        THEN jsonb_build_array(jsonb_build_object('category_id', c.id, 'category', c.name, 'amount_santim', p.budget_santim))
                        ELSE '[]'::jsonb END,
                   'Initial budget', p.created_at, p.created_at
            FROM projects p JOIN budget_categories c ON c.organization_id = p.organization_id AND c.name = 'Other'
        ");
    }

    public function down(): void
    {
        foreach (['report_exports', 'budget_alerts', 'expenses', 'budget_revisions', 'budget_lines', 'budget_categories'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('budget_version'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('receipt_required_above_santim'));
    }
};
