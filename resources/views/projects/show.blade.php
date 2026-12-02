@extends('layouts.app')

@section('title', $project->name)

{{-- A project's overview: money first, then dates and milestones, then the tasks. Its set-up is on the Settings tab. --}}
@section('content')
    @include('partials.live-changes', ['url' => route('live.project', [$organization, $project]), 'stamp' => \App\Support\LiveChanges::forProject($project)['stamp']])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        {{ $project->name }}
    </p>

    @include('projects.partials.header', ['heading' => true])

    @if ($project->isArchived())
        <div class="notice flex flex-wrap items-center justify-between gap-3 border border-line bg-page">
            <span>{{ __('This project is archived. It stays readable and can be restored at any time.') }}</span>
            @if ($role->canManage())
                <form method="POST" action="{{ route('projects.unarchive', [$organization, $project]) }}">
                    @csrf
                    <button type="submit" class="button button-quiet">{{ __('Unarchive') }}</button>
                </form>
            @endif
        </div>
    @endif

    @if ($project->description)
        <p>{{ $project->description }}</p>
    @endif

    <section class="card">
        <h2>{{ __('Spent vs budget') }}</h2>

        @include('dashboard.partials.project-figures', ['project' => $project])
    </section>

    @includeIf('projects.partials.overview')

    @include('tasks.partials.list')
@endsection
