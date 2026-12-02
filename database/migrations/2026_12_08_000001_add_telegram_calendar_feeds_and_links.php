<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Integrations: Telegram notifications, calendar feeds, chat-channel webhooks
 * (Slack, Teams) and attachments that are links to cloud files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->bigInteger('telegram_chat_id')->nullable()->unique();
            // A one-time code the person sends to the bot to link their account.
            $table->string('telegram_link_code', 40)->nullable()->unique();
            $table->timestamp('telegram_link_expires_at')->nullable();
            // The private calendar feed URL: the token is kept encrypted to show again, and hashed to look up.
            $table->text('calendar_token')->nullable();
            $table->string('calendar_token_hash', 64)->nullable()->unique();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->text('calendar_token')->nullable();
            $table->string('calendar_token_hash', 64)->nullable()->unique();
        });

        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->boolean('telegram')->default(true);
        });

        Schema::table('webhook_endpoints', function (Blueprint $table) {
            // json: our signed payload. slack / teams: a chat message.
            $table->string('format', 10)->default('json');
        });
        DB::statement("ALTER TABLE webhook_endpoints ADD CONSTRAINT webhook_endpoints_format_check CHECK (format IN ('json', 'slack', 'teams'))");

        Schema::table('attachments', function (Blueprint $table) {
            // A link to a file kept elsewhere (Google Drive, OneDrive, Dropbox) instead of an upload.
            $table->string('url', 2000)->nullable();
            $table->string('path')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn('url'));
        Schema::table('webhook_endpoints', fn (Blueprint $table) => $table->dropColumn('format'));
        Schema::table('notification_preferences', fn (Blueprint $table) => $table->dropColumn('telegram'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['calendar_token', 'calendar_token_hash']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['telegram_chat_id', 'telegram_link_code', 'telegram_link_expires_at', 'calendar_token', 'calendar_token_hash']));
    }
};
