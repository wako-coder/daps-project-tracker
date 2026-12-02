<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guests: people outside the organization (a client, a consultant) who may
 * follow chosen projects. They are not members: they see only the shared
 * pages of their projects, never budgets, costs or anything else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_guests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_comment')->default(false);
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->unique(['project_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('guest_invitations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->string('email');
            $table->boolean('can_comment')->default(false);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->unique(['project_id', 'email']);
        });

        TenantSchema::protect('project_guests');
        TenantSchema::protect('guest_invitations');
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_invitations');
        Schema::dropIfExists('project_guests');
    }
};
