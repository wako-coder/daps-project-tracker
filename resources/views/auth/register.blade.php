@extends('layouts.app')

@section('title', __('Register'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Create an account') }}</h1>

        <form method="POST" action="{{ route('register') }}" class="stack">
            @csrf

            <label>
                {{ __('Name') }}
                <input type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name">
            </label>

            <label>
                {{ __('Email') }}
                <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
            </label>

            <label>
                <span>{{ __('Password') }} <span class="muted">{{ __('(at least 8 characters)') }}</span></span>
                <input type="password" name="password" required autocomplete="new-password">
            </label>

            <label>
                {{ __('Confirm password') }}
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>

            <button type="submit" class="button">{{ __('Register') }}</button>
        </form>

        <p class="muted text-sm">{{ __('By registering you agree to the') }} <a href="{{ route('legal.terms') }}">{{ __('Terms of service') }}</a> {{ __('and the') }} <a href="{{ route('legal.privacy') }}">{{ __('Privacy policy') }}</a>.</p>
        <p class="muted">{{ __('Already registered?') }} <a href="{{ route('login') }}">{{ __('Log in') }}</a></p>
    </section>
@endsection
