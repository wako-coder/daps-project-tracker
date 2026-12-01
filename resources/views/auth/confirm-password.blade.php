@extends('layouts.app')

@section('title', __('Confirm your password'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Confirm your password') }}</h1>
        <p class="muted">{{ __('For your security, enter your password again to continue.') }}</p>

        <form method="POST" action="{{ route('password.confirm.store') }}" class="stack">
            @csrf

            <label>
                {{ __('Password') }}
                <input type="password" name="password" required autofocus autocomplete="current-password">
            </label>

            <button type="submit" class="button">{{ __('Continue') }}</button>
        </form>
    </section>
@endsection
