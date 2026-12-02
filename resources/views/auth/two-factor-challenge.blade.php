@extends('layouts.auth')

@section('title', __('Two-factor code'))

@section('content')
    <section class="card card-narrow" x-data="{ recovery: false }">
        <h1>{{ __('Two-factor code') }}</h1>

        <form method="POST" action="{{ route('two-factor.login') }}" class="stack">
            @csrf

            <label x-show="! recovery">
                {{ __('Code from your authenticator app') }}
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus x-bind:disabled="recovery">
            </label>

            <label x-show="recovery" x-cloak>
                {{ __('Recovery code') }}
                <input type="text" name="recovery_code" autocomplete="off" x-bind:disabled="! recovery">
            </label>

            <button type="submit" class="button">{{ __('Log in') }}</button>
        </form>

        <p class="muted mt-4">
            <button type="button" class="link-button" x-show="! recovery" x-on:click="recovery = true">{{ __('Use a recovery code instead') }}</button>
            <button type="button" class="link-button" x-show="recovery" x-cloak x-on:click="recovery = false">{{ __('Use the authenticator app instead') }}</button>
        </p>
    </section>
@endsection
