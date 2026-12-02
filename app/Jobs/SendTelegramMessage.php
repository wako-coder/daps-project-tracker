<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;

/** Sends one message to a Telegram chat. A chat that has blocked the bot is unlinked. */
class SendTelegramMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $chatId, public string $text) {}

    public function backoff(): array
    {
        return [30, 300];
    }

    public function handle(): void
    {
        $token = config('services.telegram.bot_token');
        if (blank($token)) {
            return;
        }

        $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $this->chatId,
            'text' => $this->text,
            'disable_web_page_preview' => true,
        ]);

        // 403: the person blocked the bot or deleted the chat.
        if ($response->status() === 403) {
            User::where('telegram_chat_id', $this->chatId)->update(['telegram_chat_id' => null]);

            return;
        }

        $response->throwIf($response->serverError() || $response->status() === 429);
    }
}
