<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · Hojiko</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#1d5c48">
    <link rel="icon" type="image/svg+xml" href="/brand/hojiko-mark.svg">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
{{-- Log in, sign up and the other account pages: the form on one side, the product on the other. --}}
<body class="min-h-screen">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-surface focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    <div class="grid min-h-screen lg:grid-cols-2">
        <div class="flex flex-col px-4 py-6 sm:px-10">
            <div class="flex items-center justify-between gap-4">
                <a class="no-underline" href="{{ route('home') }}"><x-logo /></a>
                @include('partials.language-switch')
            </div>

            <main id="main" class="mx-auto my-auto w-full max-w-md py-10">
                @include('partials.flash')
                @yield('content')
            </main>

            <p class="muted m-0 text-xs">
                <a class="text-muted" href="{{ route('legal.terms') }}">{{ __('Terms of service') }}</a> ·
                <a class="text-muted" href="{{ route('legal.privacy') }}">{{ __('Privacy policy') }}</a>
            </p>
        </div>

        <aside class="auth-panel hidden lg:flex" aria-hidden="true">
            <p class="auth-panel-title">{{ __('Know where every birr of a project has gone') }}</p>
            <p class="m-0 max-w-md opacity-85">{{ __('Plan the work, set the budget by category, record expenses with receipts, and approve them. See spent against budget at any moment.') }}</p>
            <img src="{{ asset('images/landing/overview.jpg') }}" width="1280" height="800" alt="" class="auth-panel-shot">
        </aside>
    </div>

    @livewireScripts
</body>
</html>
