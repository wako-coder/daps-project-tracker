{{--
    The signed-in person at the right of the top bar: their initials in a
    coloured circle, and a menu with their account, the language and log out.
--}}
@php($user = auth()->user())
@php($initials = mb_strtoupper(collect(preg_split('/\s+/u', trim($user->name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->join('')))

<div class="relative" x-data="{ open: false }"
     x-on:keydown.escape="if (open) { open = false; $refs.button.focus() }" x-on:click.outside="open = false">
    <button type="button" x-ref="button" class="avatar-button" data-tour="language" x-on:click="open = ! open"
            x-bind:aria-expanded="open.toString()" aria-controls="user-menu">
        <span class="avatar" aria-hidden="true">{{ $initials }}</span>
        <span class="hidden max-w-36 truncate text-sm font-semibold lg:inline">{{ $user->name }}</span>
        <span class="sr-only">{{ __('Your account') }}</span>
        <svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" class="hidden shrink-0 text-muted lg:block"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>

    <div id="user-menu" class="menu-popover right-0 w-64" x-show="open" x-cloak x-transition.opacity.duration.100ms>
        <div class="flex items-center gap-3 border-b border-line p-3">
            <span class="avatar avatar-large" aria-hidden="true">{{ $initials }}</span>
            <span class="min-w-0">
                <span class="block truncate font-semibold">{{ $user->name }}</span>
                <span class="block truncate text-xs text-muted">{{ $user->email }}</span>
            </span>
        </div>
        <div class="p-1">
            <a class="menu-item" href="{{ route('profile.show') }}">{{ __('Your account') }}</a>
            <a class="menu-item" href="{{ route('notifications.index') }}">{{ __('Notifications') }}</a>
            @if ($user->is_platform_admin)
                <a class="menu-item" href="{{ route('platform.organizations') }}">{{ __('Service admin') }}</a>
            @endif
        </div>
        <div class="border-t border-line px-3 py-2">
            <p class="mb-1 text-xs text-muted">{{ __('Language') }}</p>
            @include('partials.language-switch')
        </div>
        <div class="border-t border-line p-1">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="menu-item">{{ __('Log out') }}</button>
            </form>
        </div>
    </div>
</div>
