@extends('layouts.app')

@section('title', __('Sign in with your company account'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Sign in with your company account') }}</h1>
        <p class="muted">{{ __('If your organization uses single sign-on (Google Workspace, Microsoft, Okta and others), enter your work email. You will continue on your company\'s sign-in page.') }}</p>

        <form method="POST" action="{{ route('sso.start') }}" class="stack">
            @csrf
            <label>{{ __('Work email') }} <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"></label>
            <div><button type="submit" class="button">{{ __('Continue') }}</button></div>
        </form>

        <p class="muted mt-4"><a href="{{ route('login') }}">{{ __('Sign in with a password instead') }}</a></p>
    </section>
@endsection
