@extends('layouts.app')

@section('title', __('Invitation'))

@section('content')
    <section class="card card-narrow">
        <h1>{{ __('Follow :project', ['project' => $invitation->project->name]) }}</h1>

        <p>{{ __(':organization invited you to follow this project as a guest. You will see its tasks, milestones and files.', ['organization' => $invitation->project->organization->name]) }}</p>

        <form method="POST" action="{{ route('shared.invitations.accept', $token) }}" class="actions">
            @csrf
            <button type="submit" class="button">{{ __('Accept invitation') }}</button>
            <a href="{{ route('organizations.index') }}">{{ __('Not now') }}</a>
        </form>

        <p class="muted">{{ __('This invitation expires on :date.', ['date' => \App\Support\Dates::format($invitation->expires_at)]) }}</p>
    </section>
@endsection
