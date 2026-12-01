@extends('layouts.app')

@section('title', __('Edit task'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->reference() }}</a> /
        {{ __('Edit task') }}
    </p>

    <section class="card card-narrow">
        <h1>{{ __('Edit task') }}</h1>

        <form method="POST" action="{{ route('tasks.update', [$organization, $project, $task]) }}" class="stack">
            @csrf
            @method('PUT')

            @include('tasks.fields', ['task' => $task])

            <div class="actions">
                <button type="submit" class="button">{{ __('Save changes') }}</button>
                <a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ __('Cancel') }}</a>
            </div>
        </form>
    </section>
@endsection
