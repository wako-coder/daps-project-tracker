{{-- What the signed-in user wants to be told about, and how. No saved row for a kind means both are on. --}}
@php
    $savedPreferences = auth()->user()->notificationPreferences()->get()->keyBy('event');
@endphp
<section class="card" id="notification-settings">
    <h2>{{ __('Notification settings') }}</h2>
    <p class="muted">{{ __('Assignments and mentions are emailed as they happen. Everything else arrives in one email each morning, listing what you have not read yet.') }}</p>

    <form method="POST" action="{{ route('notifications.preferences.update') }}">
        @csrf
        @method('PUT')

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('Tell me when') }}</th>
                        <th scope="col">{{ __('In the app') }}</th>
                        <th scope="col">{{ __('Email') }}</th>
                        @if (auth()->user()->telegram_chat_id)
                            <th scope="col">{{ __('Telegram') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach (\App\Support\Notifications\Notifier::eventLabels() as $event => $label)
                        <tr>
                            <th scope="row" class="font-normal">{{ $label }}</th>
                            @foreach (['in_app' => __('In the app'), 'email' => __('Email'), ...(auth()->user()->telegram_chat_id ? ['telegram' => __('Telegram')] : [])] as $channel => $channelLabel)
                                <td>
                                    <input type="checkbox" name="preferences[{{ $event }}][{{ $channel }}]" value="1"
                                           aria-label="{{ $label }}: {{ $channelLabel }}"
                                           @checked($savedPreferences->get($event)?->{$channel} ?? true)>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="mb-0 mt-4"><button type="submit" class="button">{{ __('Save') }}</button></p>
    </form>
</section>
