<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Hojiko</title>
    <meta name="description" content="@yield('description')">
    <link rel="canonical" href="{{ url()->current() }}">
    {{-- How a shared link looks on Telegram, WhatsApp, LinkedIn and the like. --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Hojiko">
    <meta property="og:title" content="@yield('title') · Hojiko">
    <meta property="og:description" content="@yield('description')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('images/landing/share.jpg') }}">
    <meta property="og:image:width" content="1800">
    <meta property="og:image:height" content="945">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#1d5c48">
    <link rel="icon" type="image/svg+xml" href="/brand/hojiko-mark.svg">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-surface focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    <header class="sticky top-0 z-30 border-b border-line bg-page/90 backdrop-blur" x-data="{ open: false }">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
            <a class="no-underline" href="{{ route('home') }}"><x-logo /></a>

            <nav class="hidden items-center gap-6 text-sm font-semibold lg:flex" aria-label="{{ __('Main') }}">
                <a class="text-ink no-underline hover:text-accent" href="{{ route('home') }}#features">{{ __('Features') }}</a>
                <a class="text-ink no-underline hover:text-accent" href="{{ route('home') }}#pricing">{{ __('Pricing') }}</a>
                <a class="text-ink no-underline hover:text-accent" href="{{ route('home') }}#faq">{{ __('Questions') }}</a>
            </nav>

            <div class="hidden items-center gap-4 lg:flex">
                @include('partials.language-switch')
                <a class="text-sm font-semibold text-ink no-underline hover:text-accent" href="{{ route('login') }}">{{ __('Log in') }}</a>
                <a class="button" href="{{ route('register') }}">{{ __('Start a free trial') }}</a>
            </div>

            <button type="button" class="rounded border border-line px-3 py-1 text-sm font-semibold lg:hidden"
                    x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="site-menu">{{ __('Menu') }}</button>
        </div>

        <div id="site-menu" class="border-t border-line px-4 py-4 lg:hidden" x-show="open" x-cloak>
            <nav class="flex flex-col gap-3 font-semibold" aria-label="{{ __('Main') }}">
                <a class="text-ink no-underline" href="{{ route('home') }}#features" x-on:click="open = false">{{ __('Features') }}</a>
                <a class="text-ink no-underline" href="{{ route('home') }}#pricing" x-on:click="open = false">{{ __('Pricing') }}</a>
                <a class="text-ink no-underline" href="{{ route('home') }}#faq" x-on:click="open = false">{{ __('Questions') }}</a>
                <a class="text-ink no-underline" href="{{ route('login') }}">{{ __('Log in') }}</a>
            </nav>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                @include('partials.language-switch')
                <a class="button" href="{{ route('register') }}">{{ __('Start a free trial') }}</a>
            </div>
        </div>
    </header>

    <main id="main">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="border-t border-line bg-surface">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 md:grid-cols-[2fr_1fr_1fr]">
            <div>
                <x-logo />
                <p class="muted mt-3 max-w-sm text-sm">{{ __('Project budgets you can trust, for teams in Ethiopia.') }} {{ __('Built by :name.', ['name' => 'Wakweya Kumsa']) }}</p>
            </div>
            <nav aria-label="{{ __('Product') }}">
                <h2 class="mb-2 text-sm">{{ __('Product') }}</h2>
                <ul class="m-0 flex list-none flex-col gap-2 p-0 text-sm">
                    <li><a href="{{ route('home') }}#features">{{ __('Features') }}</a></li>
                    <li><a href="{{ route('home') }}#pricing">{{ __('Pricing') }}</a></li>
                    <li><a href="{{ route('home') }}#faq">{{ __('Questions') }}</a></li>
                    <li><a href="{{ route('developers') }}">{{ __('API documentation') }}</a></li>
                </ul>
            </nav>
            <nav aria-label="{{ __('Legal') }}">
                <h2 class="mb-2 text-sm">{{ __('Legal') }}</h2>
                <ul class="m-0 flex list-none flex-col gap-2 p-0 text-sm">
                    <li><a href="{{ route('legal.terms') }}">{{ __('Terms of service') }}</a></li>
                    <li><a href="{{ route('legal.privacy') }}">{{ __('Privacy policy') }}</a></li>
                </ul>
            </nav>
        </div>
        <p class="muted mx-auto max-w-6xl border-t border-line px-4 py-4 text-xs">© {{ now()->year }} Wakweya Kumsa</p>
    </footer>

    @livewireScripts
</body>
</html>
