{{-- The person's Telegram link and calendar feed, on the profile page. --}}
@php($me = auth()->user())
@php($feed = \App\Support\Integrations\CalendarFeed::url($me))
<section class="card" id="connections">
    <h2>{{ __('Telegram and calendar') }}</h2>

    @if (\App\Support\Integrations\Telegram::enabled())
        <h3>{{ __('Telegram') }}</h3>
        @if ($me->telegram_chat_id)
            <p>{{ __('Connected. Notifications you choose above also come to Telegram.') }}</p>
            <form method="POST" action="{{ route('profile.telegram.disconnect') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="button button-quiet">{{ __('Disconnect Telegram') }}</button>
            </form>
        @else
            <p class="muted text-sm">{{ __('Get your notifications in Telegram. The button opens our bot; press Start there to finish.') }}</p>
            <form method="POST" action="{{ route('profile.telegram.connect') }}" target="_blank">
                @csrf
                <button type="submit" class="button">{{ __('Connect Telegram') }}</button>
            </form>
        @endif
    @endif

    <h3>{{ __('Calendar feed') }}</h3>
    <p class="muted text-sm">{{ __('Your tasks with due dates in Google Calendar, Outlook or your phone. Add the link as a calendar "from URL"; it updates by itself. Keep the link private: anyone with it can see your tasks.') }}</p>
    @if ($feed)
        <p><input type="text" readonly value="{{ $feed }}" class="w-full font-mono text-sm" onclick="this.select()" aria-label="{{ __('Calendar link') }}"></p>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('profile.calendar.reset') }}" onsubmit="return confirm(@js(__('Make a new link? The old one will stop working.')))">
                @csrf
                <button type="submit" class="button button-quiet">{{ __('Make a new link') }}</button>
            </form>
            <form method="POST" action="{{ route('profile.calendar.stop') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="link-button danger">{{ __('Turn off') }}</button>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('profile.calendar.reset') }}">
            @csrf
            <button type="submit" class="button">{{ __('Make my calendar link') }}</button>
        </form>
    @endif
</section>
