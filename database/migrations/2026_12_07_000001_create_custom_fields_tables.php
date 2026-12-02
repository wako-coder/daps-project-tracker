<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Task fields a team defines for itself, e.g. "Contractor" or "Floor". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            // Null: the field is on every project of the organization.
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('name', 60);
            $table->string('type', 10);
            // The choices of a select field.
            $table->jsonb('options')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('show_in_list')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->unique(['id', 'organization_id']);
            $table->index(['organization_id', 'project_id']);
        });
        DB::statement("ALTER TABLE custom_fields ADD CONSTRAINT custom_fields_type_check CHECK (type IN ('text', 'number', 'date', 'select', 'checkbox'))");

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('custom_field_id');
            $table->string('value', 500);

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['custom_field_id', 'organization_id'])->references(['id', 'organization_id'])->on('custom_fields')->cascadeOnDelete();
            $table->unique(['task_id', 'custom_field_id']);
            $table->index(['custom_field_id', 'value']);
        });

        TenantSchema::protect('custom_fields');
        TenantSchema::protect('custom_field_values');
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_fields');
    }
};
