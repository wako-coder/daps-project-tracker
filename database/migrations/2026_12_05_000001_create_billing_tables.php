<?php

use App\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans and payments. Each organization has one subscription; payments are
 * recorded against it and each paid one gets a numbered invoice.
 *
 * Existing organizations start a 14-day trial of the Team plan, like new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // Set by the service's own staff; a suspended organization cannot be opened.
            $table->timestamp('suspended_at')->nullable();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan', 20);
            $table->string('status', 20);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN ('trialing', 'active', 'past_due', 'canceled'))");

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            // Our reference for the payment; the payer quotes it, the provider echoes it. Unique, so a payment is never applied twice.
            $table->string('provider_reference', 100)->unique();
            $table->string('plan', 20);
            $table->unsignedSmallInteger('months');
            $table->bigInteger('amount_santim');
            $table->char('currency', 3)->default('ETB');
            $table->string('status', 20)->default('pending');
            $table->string('note', 500)->nullable();
            $table->jsonb('raw')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index('status');
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('pending', 'succeeded', 'failed', 'refunded'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount_santim >= 0 AND months > 0)');

        // Invoice numbers run in one unbroken sequence across the whole service.
        DB::statement('CREATE SEQUENCE IF NOT EXISTS invoice_number_seq');

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->unique()->constrained();
            $table->string('number', 30)->unique();
            $table->bigInteger('amount_santim');
            $table->char('currency', 3)->default('ETB');
            $table->string('plan', 20);
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        foreach (['subscriptions', 'payments', 'invoices'] as $table) {
            TenantSchema::protect($table);
        }

        DB::statement("
            INSERT INTO subscriptions (organization_id, plan, status, trial_ends_at, created_at, updated_at)
            SELECT id, 'team', 'trialing', now() + interval '14 days', now(), now() FROM organizations
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        DB::statement('DROP SEQUENCE IF EXISTS invoice_number_seq');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
    }
};
