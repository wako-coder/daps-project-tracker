@extends('layouts.app')

@section('title', __('Reset password'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Reset password') }}</h1>
        <p class="muted">{{ __('Enter your email and we will send you a link to choose a new password.') }}</p>

        <form method="POST" action="{{ route('password.email') }}" class="stack">
            @csrf

            <label>
                {{ __('Email') }}
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </label>

            <button type="submit" class="button">{{ __('Send reset link') }}</button>
        </form>

        <p class="muted mt-4"><a href="{{ route('login') }}">{{ __('Back to log in') }}</a></p>
    </section>
@endsection
