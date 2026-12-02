@extends('layouts.app')

@section('title', __('Shared with me'))

@section('content')
    <h1>{{ __('Shared with me') }}</h1>

    <section class="card">
        <p class="muted text-sm">{{ __('Projects other organizations have invited you to follow.') }}</p>

        @if ($guests->isEmpty())
            <p class="empty">{{ __('No project is shared with you.') }}</p>
        @else
            <ul class="m-0 flex list-none flex-col gap-3 p-0">
                @foreach ($guests as $guest)
                    <li>
                        <a href="{{ route('shared.show', $guest->project_id) }}"><strong>{{ $guest->project->name }}</strong></a>
                        <span class="muted">· {{ $guest->project->organization->name }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
