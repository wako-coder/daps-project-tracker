<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Support\Integrations\CalendarFeed;
use App\Support\Integrations\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A person's own connections: Telegram and their calendar feed. */
class ConnectionsController extends Controller
{
    /** A fresh one-time link to the bot. */
    public function connectTelegram(Request $request): RedirectResponse
    {
        abort_unless(Telegram::enabled(), 404);

        return redirect()->away(Telegram::linkUrl($request->user()));
    }

    public function disconnectTelegram(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['telegram_chat_id' => null, 'telegram_link_code' => null])->save();

        return back()->with('status', __('Telegram disconnected.'));
    }

    public function resetCalendar(Request $request): RedirectResponse
    {
        CalendarFeed::reset($request->user());

        return back()->with('status', __('A new calendar link was made. The old one no longer works.'));
    }

    public function stopCalendar(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => null, 'calendar_token_hash' => null])->save();

        return back()->with('status', __('The calendar link was turned off.'));
    }
}
