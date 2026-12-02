<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Jobs\SendTelegramMessage;
use App\Support\Integrations\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Messages sent to the bot, delivered by Telegram. The address holds a
 * secret, and Telegram repeats it in a header (set with setWebhook's
 * secret_token), so nobody else can post here.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret): JsonResponse
    {
        $expected = Telegram::webhookSecret();
        abort_unless(Telegram::enabled() && hash_equals($expected, $secret)
            && hash_equals($expected, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 404);

        if ($reply = Telegram::handle($request->json()->all())) {
            SendTelegramMessage::dispatch(...$reply);
        }

        return response()->json(['ok' => true]);
    }
}
