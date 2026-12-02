<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two project records: the register of risks and issues, and the hours people
 * spend, priced at each member's hourly rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            // risk: might happen. issue: is happening now.
            $table->string('kind', 10)->default('risk');
            $table->string('title');
            $table->text('description')->nullable();
            // 1 (very low) to 5 (very high). An issue has already happened, so its likelihood is 5.
            $table->unsignedSmallInteger('likelihood');
            $table->unsignedSmallInteger('impact');
            $table->string('status', 15)->default('open');
            $table->text('response')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('review_date')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['project_id', 'status']);
        });
        DB::statement("ALTER TABLE risks ADD CONSTRAINT risks_kind_check CHECK (kind IN ('risk', 'issue'))");
        DB::statement("ALTER TABLE risks ADD CONSTRAINT risks_status_check CHECK (status IN ('open', 'mitigating', 'closed'))");
        DB::statement('ALTER TABLE risks ADD CONSTRAINT risks_scale_check CHECK (likelihood BETWEEN 1 AND 5 AND impact BETWEEN 1 AND 5)');

        Schema::table('organization_user', function (Blueprint $table) {
            // What an hour of this member's time costs the organization, for labour costs from time logged.
            $table->bigInteger('hourly_rate_santim')->nullable();
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('spent_on');
            $table->unsignedInteger('minutes');
            $table->string('note', 500)->nullable();
            // The rate at the time the hours were logged; a later change of rate does not rewrite the past.
            $table->bigInteger('hourly_rate_santim')->default(0);
            $table->bigInteger('cost_santim')->default(0);
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['project_id', 'spent_on']);
            $table->index(['user_id', 'spent_on']);
        });
        DB::statement('ALTER TABLE time_entries ADD CONSTRAINT time_entries_minutes_check CHECK (minutes BETWEEN 1 AND 1440)');

        TenantSchema::protect('risks');
        TenantSchema::protect('time_entries');
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::table('organization_user', fn (Blueprint $table) => $table->dropColumn('hourly_rate_santim'));
        Schema::dropIfExists('risks');
    }
};
