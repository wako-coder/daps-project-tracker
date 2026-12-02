@extends('layouts.app')

@section('title', __('Invitation'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Join :organization', ['organization' => $organization->name]) }}</h1>

        <p>
            {{ __('You have been invited to join') }} <strong>{{ $organization->name }}</strong>
            {{ __('as') }} <span class="badge">{{ $invitation->role->label() }}</span>.
        </p>

        <form method="POST" action="{{ route('invitations.accept', $token) }}" class="actions">
            @csrf
            <button type="submit" class="button">{{ __('Accept invitation') }}</button>
            <a href="{{ route('organizations.index') }}">{{ __('Not now') }}</a>
        </form>

        <p class="muted">{{ __('This invitation expires on :date.', ['date' => \App\Support\Dates::format($invitation->expires_at)]) }}</p>
    </section>
@endsection
