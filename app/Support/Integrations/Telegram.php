<?php

namespace App\Support\Integrations;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Notifications by Telegram. A person links their account by opening the
 * bot with a one-time code (t.me/<bot>?start=<code>); the bot's webhook
 * receives "/start <code>" and stores their chat id. "/stop" unlinks.
 *
 * Off unless TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME are set.
 */
class Telegram
{
    /** How long a link code works. */
    public const CODE_MINUTES = 30;

    public static function enabled(): bool
    {
        return filled(config('services.telegram.bot_token')) && filled(config('services.telegram.bot_username'));
    }

    /** A new one-time code for the person, and the link that sends it to the bot. */
    public static function linkUrl(User $user): string
    {
        $code = Str::random(32);
        $user->forceFill(['telegram_link_code' => $code, 'telegram_link_expires_at' => now()->addMinutes(self::CODE_MINUTES)])->save();

        return 'https://t.me/'.config('services.telegram.bot_username').'?start='.$code;
    }

    /** The secret part of the webhook address Telegram calls. */
    public static function webhookSecret(): string
    {
        return (string) (config('services.telegram.webhook_secret') ?: hash_hmac('sha256', 'telegram-webhook', (string) config('app.key')));
    }

    /**
     * Handle a message sent to the bot. Returns the reply, or null for none.
     *
     * @param  array<string, mixed>  $update  Telegram's update object
     */
    public static function handle(array $update): ?array
    {
        $chatId = $update['message']['chat']['id'] ?? null;
        $text = trim((string) ($update['message']['text'] ?? ''));

        if (! is_int($chatId) || $text === '') {
            return null;
        }

        if (preg_match('/^\/start\s+([A-Za-z0-9]{32})$/', $text, $m)) {
            $user = User::where('telegram_link_code', $m[1])->where('telegram_link_expires_at', '>', now())->first();

            if ($user === null) {
                return [$chatId, __('This link has expired. Open your profile in Project Tracker and press "Connect Telegram" again.')];
            }

            // One chat belongs to one account.
            User::where('telegram_chat_id', $chatId)->whereKeyNot($user->id)->update(['telegram_chat_id' => null]);
            $user->forceFill(['telegram_chat_id' => $chatId, 'telegram_link_code' => null, 'telegram_link_expires_at' => null])->save();

            return [$chatId, __('Connected. Your Project Tracker notifications will come here, :name. Send /stop to end them.', ['name' => $user->name])];
        }

        if ($text === '/stop') {
            User::where('telegram_chat_id', $chatId)->update(['telegram_chat_id' => null]);

            return [$chatId, __('Disconnected. You will get no more notifications here.')];
        }

        return [$chatId, __('To get notifications here, open your profile in Project Tracker and press "Connect Telegram".')];
    }
}
