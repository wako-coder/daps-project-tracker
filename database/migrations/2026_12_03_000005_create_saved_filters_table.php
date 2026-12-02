<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('scope', 20)->default('tasks');
            $table->jsonb('query');
            // Shared filters are visible to everyone in the organization.
            $table->boolean('is_shared')->default(false);
            $table->timestamps();

            $table->index(['organization_id', 'user_id']);
        });

        TenantSchema::protect('saved_filters');
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_filters');
    }
};
