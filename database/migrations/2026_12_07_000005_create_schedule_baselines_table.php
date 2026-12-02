<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A project's planned dates saved at a moment, to see later how far the plan has moved. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_baselines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->string('name', 100);
            // Task id => [start date, due date].
            $table->jsonb('dates');
            $table->date('finish_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
        });

        TenantSchema::protect('schedule_baselines');
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_baselines');
    }
};
