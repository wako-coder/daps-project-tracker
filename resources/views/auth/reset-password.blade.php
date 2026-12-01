@extends('layouts.app')

@section('title', __('Choose a new password'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Choose a new password') }}</h1>

        <form method="POST" action="{{ route('password.update') }}" class="stack">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <label>
                {{ __('Email') }}
                <input type="email" name="email" value="{{ old('email', $request->email) }}" required autocomplete="username">
            </label>

            <label>
                <span>{{ __('New password') }} <span class="muted">{{ __('(at least 8 characters)') }}</span></span>
                <input type="password" name="password" required autofocus autocomplete="new-password">
            </label>

            <label>
                {{ __('Confirm password') }}
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>

            <button type="submit" class="button">{{ __('Save new password') }}</button>
        </form>
    </section>
@endsection
