@extends('layouts.app')

@section('title', __('Check your email'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Check your email') }}</h1>

        <p>{{ __('We sent a link to :email. Open it to confirm the address is yours, then you can continue.', ['email' => auth()->user()->email]) }}</p>

        @if (session('status') === 'verification-link-sent')
            <p class="notice notice-ok" role="status">{{ __('A new link has been sent.') }}</p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}" class="actions">
            @csrf
            <button type="submit" class="button">{{ __('Send the link again') }}</button>
            <a href="{{ route('profile.show') }}">{{ __('Change email address') }}</a>
        </form>
    </section>
@endsection
