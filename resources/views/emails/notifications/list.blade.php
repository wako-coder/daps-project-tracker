{{-- One notification (sent at once) or the daily digest of several. Rendered in the recipient's language. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<body style="margin:0; padding:24px; background:#f6f7f9; font-family:Segoe UI, Arial, sans-serif; color:#1c2430;">
    <div style="max-width:520px; margin:0 auto; background:#ffffff; border:1px solid #dfe3ea; border-radius:8px; padding:24px;">
        <h1 style="font-size:18px; margin:0 0 16px; line-height:1.4;">{{ $heading }}</h1>

        @foreach ($items as $item)
            @php
                $link = url(\App\Support\Notifications\Notifier::safePath($item['url'] ?? null) ?? route('notifications.index', absolute: false));
            @endphp
            <div style="margin:0 0 16px; padding:0 0 16px; border-bottom:1px solid #dfe3ea;">
                @unless ($single)
                    <p style="margin:0 0 4px; line-height:1.5;">{{ \App\Support\Notifications\Notifier::text($item) }}</p>
                @endunless
                <p style="margin:0 0 8px; color:#5d6878; font-size:14px;">{{ $item['organization'] ?? '' }}</p>
                <p style="margin:0; font-size:14px; word-break:break-all;">
                    <a href="{{ $link }}" style="color:#1f6f5c; font-weight:600;">{{ __('Open in Project Tracker') }}</a><br>
                    <span style="color:#5d6878;">{{ $link }}</span>
                </p>
            </div>
        @endforeach

        <p style="margin:0; line-height:1.5; color:#5d6878; font-size:14px;">
            {{ __('You can choose which emails you get on your notifications page:') }}
            <a href="{{ route('notifications.index') }}" style="color:#1f6f5c;">{{ route('notifications.index') }}</a>
        </p>
    </div>
</body>
</html>
