<?php

namespace App\Console\Commands;

use App\Support\Integrations\Telegram;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Tells Telegram where to deliver messages sent to the bot. Run once per deployment address. */
class SetTelegramWebhook extends Command
{
    protected $signature = 'telegram:set-webhook';

    protected $description = 'Point the Telegram bot at this application';

    public function handle(): int
    {
        if (! Telegram::enabled()) {
            $this->error('Set TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME first.');

            return self::FAILURE;
        }

        $response = Http::post('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/setWebhook', [
            'url' => route('telegram.webhook', Telegram::webhookSecret()),
            'secret_token' => Telegram::webhookSecret(),
            'allowed_updates' => ['message'],
        ]);

        $this->line($response->json('description') ?? $response->body());

        return $response->json('ok') ? self::SUCCESS : self::FAILURE;
    }
}
