<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single sign-on through an organization's own identity provider (OpenID
 * Connect: Google Workspace, Microsoft Entra ID, Okta and others), and the
 * email domains it vouches for. A domain counts only once proven with a DNS
 * record, so no organization can sign in as people of a domain it does not own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_connections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->unique();
            $table->string('issuer', 500);
            $table->string('client_id', 500);
            $table->text('client_secret');
            // The role of a person who joins by signing in for the first time.
            $table->string('default_role', 10)->default('member');
            // People of the organization's domains must use SSO (the owner keeps a password, in case the provider is down).
            $table->boolean('enforce')->default(false);
            $table->boolean('active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE sso_connections ADD CONSTRAINT sso_connections_role_check CHECK (default_role IN ('member', 'viewer'))");

        Schema::create('sso_domains', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('domain', 253);
            $table->string('verification_token', 64);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->unique(['organization_id', 'domain']);
        });
        // A domain can be proven by one organization only.
        DB::statement('CREATE UNIQUE INDEX sso_domains_verified_unique ON sso_domains (domain) WHERE verified_at IS NOT NULL');

        TenantSchema::protect('sso_connections');
        TenantSchema::protect('sso_domains');
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_domains');
        Schema::dropIfExists('sso_connections');
    }
};
