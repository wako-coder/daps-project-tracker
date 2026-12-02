{{--
    The organization switcher at the top of the sidebar: the organization in
    use, and a menu to change to another or create one. Choosing one makes it
    the default: the app opens its dashboard after every log-in
    (OrganizationController::switch, PublicController::home).
--}}
@props(['current' => null])
@php($organizations = \App\Support\Tenant::bypass(fn () => auth()->user()->organizations()->orderBy('name')->limit(50)->get(['organizations.id', 'organizations.name'])))
@php($initials = fn (string $name) => mb_strtoupper(collect(preg_split('/\s+/u', trim($name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->join('')))

<div class="relative px-3 pb-2" x-data="{ open: false }"
     x-on:keydown.escape="if (open) { open = false; $refs.button.focus() }" x-on:click.outside="open = false">
    <button type="button" x-ref="button" class="org-switch" x-on:click="open = ! open"
            x-bind:aria-expanded="open.toString()" aria-controls="organization-menu">
        @if ($current)
            <span class="org-avatar" aria-hidden="true">{{ $initials($current->name) }}</span>
            <span class="min-w-0 flex-1">
                <span class="block truncate font-semibold">{{ $current->name }}</span>
                @isset($role)
                    <span class="block text-xs font-normal text-muted">{{ __($role->value) }}</span>
                @endisset
            </span>
        @else
            <span class="min-w-0 flex-1 font-semibold">{{ __('Choose an organization') }}</span>
        @endif
        <span class="sr-only">{{ __('Change organization') }}</span>
        <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" class="shrink-0 text-muted" x-bind:class="open && 'rotate-180'"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>

    <div id="organization-menu" class="org-menu" x-show="open" x-cloak x-transition.opacity.duration.100ms>
        @if ($organizations->isNotEmpty())
            <ul class="m-0 list-none p-1">
                @foreach ($organizations as $organization)
                    @php($isCurrent = $current?->is($organization))
                    <li>
                        <form method="POST" action="{{ route('organizations.switch', $organization) }}">
                        @csrf
                        <button type="submit" class="org-menu-item" @if ($isCurrent) aria-current="true" @endif>
                            <span class="org-avatar org-avatar-small" aria-hidden="true">{{ $initials($organization->name) }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ $organization->name }}</span>
                            @if (auth()->user()->default_organization_id === $organization->id)
                                <span class="text-xs text-muted">{{ __('default') }}</span>
                            @endif
                            @if ($isCurrent)
                                <svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" class="shrink-0 text-accent"><path d="M3 8.5l3.2 3L13 4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            @endif
                        </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="border-t border-line p-1">
            <a href="{{ route('organizations.index', ['create' => 1]) }}#create" class="org-menu-item">
                <span class="org-avatar org-avatar-small org-avatar-add" aria-hidden="true">+</span>
                {{ __('Create an organization') }}
            </a>
            <a href="{{ route('organizations.index') }}" class="org-menu-item text-muted">{{ __('All organizations') }}</a>
        </div>
    </div>
</div>
