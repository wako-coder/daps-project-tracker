<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Hojiko') · Hojiko</title>
    {{-- Installable as an app on phones and computers (public/manifest.webmanifest, public/sw.js). --}}
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#1d5c48">
    <link rel="icon" type="image/svg+xml" href="/brand/hojiko-mark.svg">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('head')
</head>
<body class="min-h-screen">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-surface focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    @auth
        @php($navOrganization = request()->route('organization') instanceof \App\Models\Organization ? request()->route('organization') : null)
        <div class="md:flex md:min-h-screen" x-data="{ open: false }">
            {{-- Phone: a top bar with a menu button. The sidebar below is the same element on every screen size. --}}
            <header class="flex items-center justify-between border-b border-line bg-surface px-4 py-3 md:hidden">
                <a class="no-underline" href="{{ route('organizations.index') }}"><x-logo :size="26" /></a>
                <button type="button" class="rounded border border-line px-3 py-1 text-sm font-semibold"
                        x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="sidebar">{{ __('Menu') }}</button>
            </header>

            <aside id="sidebar"
                   class="hidden w-full shrink-0 flex-col border-b border-line bg-surface md:flex md:w-60 md:border-b-0 md:border-r"
                   x-bind:class="{ 'hidden': ! open, 'flex': open }">
                <a class="hidden px-5 py-4 no-underline md:block" href="{{ route('organizations.index') }}"><x-logo /></a>

                <nav class="flex flex-col gap-1 px-3 py-2" aria-label="{{ __('Main') }}">
                    <x-nav-link :href="route('organizations.index')" :active="request()->routeIs('organizations.index')">{{ __('Organizations') }}</x-nav-link>
                    @if (auth()->check() && \App\Support\Projects\GuestAccess::isGuest(auth()->user()))
                        <x-nav-link :href="route('shared.index')" :active="request()->routeIs('shared.*')">{{ __('Shared with me') }}</x-nav-link>
                    @endif

                    @if ($navOrganization)
                        @php($navPlan = \App\Support\Billing\PlanLimits::for($navOrganization))
                        @php($inProject = request()->route('project') !== null)
                        <p class="nav-group">{{ $navOrganization->name }}</p>
                        <x-nav-link :href="route('organizations.show', $navOrganization)" :active="request()->routeIs('organizations.show')">{{ __('Overview') }}</x-nav-link>
                        @if (Route::has('dashboard.show'))
                            <x-nav-link :href="route('dashboard.show', $navOrganization)" :active="request()->routeIs('dashboard.*')">{{ __('Dashboard') }}</x-nav-link>
                        @endif
                        @if ($navPlan->allows('goals'))
                            <x-nav-link :href="route('portfolio.show', $navOrganization)" :active="request()->routeIs('portfolio.*')">{{ __('Portfolio') }}</x-nav-link>
                            <x-nav-link :href="route('goals.index', $navOrganization)" :active="request()->routeIs('goals.*')">{{ __('Goals') }}</x-nav-link>
                        @endif

                        <p class="nav-group">{{ __('Work') }}</p>
                        @if (Route::has('projects.index'))
                            <x-nav-link data-tour="projects" :href="route('projects.index', $navOrganization)" :active="$inProject || request()->routeIs('projects.*', 'tasks.*') && ! request()->routeIs('tasks.mine')">{{ __('Projects') }}</x-nav-link>
                        @endif
                        @if (Route::has('tasks.mine'))
                            <x-nav-link data-tour="my-tasks" :href="route('tasks.mine', $navOrganization)" :active="request()->routeIs('tasks.mine')">{{ __('My tasks') }}</x-nav-link>
                        @endif
                        <x-nav-link :href="route('time.mine', $navOrganization)" :active="request()->routeIs('time.mine')">{{ __('My time') }}</x-nav-link>
                        @if ($navPlan->allows('workload'))
                            <x-nav-link :href="route('workload.show', $navOrganization)" :active="request()->routeIs('workload.*')">{{ __('Workload') }}</x-nav-link>
                        @endif

                        <p class="nav-group">{{ __('Money') }}</p>
                        @if (Route::has('expenses.index'))
                            <x-nav-link :href="route('expenses.index', $navOrganization)" :active="! $inProject && request()->routeIs('expenses.*')">{{ __('Expenses') }}</x-nav-link>
                        @endif
                        @if (Route::has('reports.index'))
                            <x-nav-link :href="route('reports.index', $navOrganization)" :active="request()->routeIs('reports.*')">{{ __('Reports') }}</x-nav-link>
                        @endif

                        @if (($role ?? null)?->canManage())
                            <p class="nav-group">{{ __('Administration') }}</p>
                            <x-nav-link data-tour="settings" :href="route('organizations.settings', $navOrganization)" :active="request()->routeIs('organizations.settings')">{{ __('Settings') }}</x-nav-link>
                            <x-nav-link :href="route('organizations.audit-log', $navOrganization)" :active="request()->routeIs('organizations.audit-log')">{{ __('Audit log') }}</x-nav-link>
                        @endif
                    @endif
                </nav>

                <div class="mt-auto flex flex-col gap-3 border-t border-line px-5 py-4 text-sm">
                    @if (auth()->user()->is_platform_admin)
                        <a href="{{ route('platform.organizations') }}" class="text-muted">{{ __('Service admin') }}</a>
                    @endif
                    <div data-tour="language">@include('partials.language-switch')</div>
                    <a href="{{ route('profile.show') }}" class="text-muted">{{ auth()->user()->name }}</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="link-button" type="submit">{{ __('Log out') }}</button>
                    </form>
                </div>
            </aside>

            <main id="main" class="min-w-0 flex-1 px-4 pb-12 pt-6 md:px-8">
                <div class="mx-auto max-w-5xl">
                    {{-- Search (inside an organization) and the notification bell, when those modules are installed. --}}
                    <div class="mb-4 flex items-center justify-end gap-3 empty:hidden">@if ($navOrganization)<div data-tour="search">@includeIf('search.partials.box', ['organization' => $navOrganization])</div>@endif <div data-tour="notifications">@includeIf('notifications.partials.bell')</div></div>
                    @include('partials.flash')
                    @yield('content')
                    @stack('tour')
                </div>
            </main>
        </div>
    @else
        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
                <a class="no-underline" href="{{ url('/') }}"><x-logo /></a>
                @include('partials.language-switch')
            </div>
        </header>

        <main id="main" class="mx-auto max-w-5xl px-4 pb-12 pt-6">
            @include('partials.flash')
            @yield('content')
        </main>
    @endauth

    @livewireScripts
</body>
</html>
