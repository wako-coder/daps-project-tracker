@extends('layouts.auth')

@section('title', __('Log in'))

@section('content')
    <section>
        <h1>{{ __('Log in') }}</h1>

        <form method="POST" action="{{ route('login') }}" class="stack">
            @csrf

            <label>
                {{ __('Email') }}
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </label>

            <label>
                {{ __('Password') }}
                <input type="password" name="password" required autocomplete="current-password">
            </label>

            <label class="flex-row items-center gap-2 font-normal">
                <input type="checkbox" name="remember" value="1">
                {{ __('Keep me signed in on this device') }}
            </label>

            <button type="submit" class="button">{{ __('Log in') }}</button>
        </form>

        <p class="mt-4"><a href="{{ route('sso.show') }}">{{ __('Sign in with your company account') }}</a></p>
        <p class="muted mt-4"><a href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a></p>
        <p class="muted">{{ __('No account yet?') }} <a href="{{ route('register') }}">{{ __('Register') }}</a></p>

        @if (\App\Support\Demo\DemoAccount::enabled())
            <div class="demo-box">
                <p class="m-0 font-semibold">{{ __('Just looking?') }}</p>
                <p class="muted mb-3 text-sm">{{ __('Open a construction company already filled in with a project, a budget and expenses. No account needed.') }}</p>
                <form method="POST" action="{{ route('demo.login') }}">
                    @csrf
                    <button type="submit" class="button button-quiet w-full">{{ __('Try the demo') }}</button>
                </form>
            </div>
        @endif
    </section>
@endsection
