{{-- One small form per language; the choice is kept in the session. --}}
<div class="flex items-center gap-2 text-sm" role="group" aria-label="{{ __('Language') }}">
    @foreach (config('tracker.locales') as $code => $name)
        @if (app()->getLocale() === $code)
            <span class="font-semibold" aria-current="true" lang="{{ $code }}">{{ $name }}</span>
        @else
            <form method="POST" action="{{ route('locale.update') }}">
                @csrf
                <input type="hidden" name="locale" value="{{ $code }}">
                <button type="submit" class="link-button" lang="{{ $code }}">{{ $name }}</button>
            </form>
        @endif
    @endforeach
</div>
