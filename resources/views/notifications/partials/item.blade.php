{{-- One notification as a link that marks it read and opens what it is about. --}}
@php
    $isUnread = $notification->read_at === null;
@endphp
<a href="{{ route('notifications.open', $notification->id) }}" class="block text-ink no-underline hover:underline">
    <span class="{{ $isUnread ? 'font-semibold' : '' }}">{{ \App\Support\Notifier::text($notification->data) }}</span>
    @if ($isUnread)
        <span class="badge badge-done">{{ __('New') }}</span>
    @endif
    <span class="block text-sm text-muted">
        {{ $notification->data['organization'] ?? '' }} ·
        <time datetime="{{ $notification->created_at->toIso8601String() }}" title="{{ $notification->created_at->timezone(auth()->user()->timezone)->format('j M Y H:i') }}">{{ $notification->created_at->diffForHumans() }}</time>
    </span>
</a>
