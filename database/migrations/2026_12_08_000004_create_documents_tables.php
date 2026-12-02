<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Project documents (meeting minutes, specifications, procedures) and every saved version of them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            // One level of nesting: a page under a page.
            $table->foreignId('parent_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('title', 200);
            // Markdown.
            $table->text('body')->nullable();
            // Goes up by one on every save; a save made from an older version is refused.
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign(['project_id', 'organization_id'])->references(['id', 'organization_id'])->on('projects')->cascadeOnDelete();
            $table->index(['project_id', 'parent_id']);
        });

        Schema::create('document_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->unique(['document_id', 'version']);
        });

        TenantSchema::protect('documents');
        TenantSchema::protect('document_revisions');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_revisions');
        Schema::dropIfExists('documents');
    }
};
