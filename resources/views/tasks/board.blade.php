@extends('layouts.app')

@section('title', __('Board').' · '.$project->name)

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Board') }}
    </p>

    <h1>{{ $project->name }}</h1>

    @include('tasks.partials.tabs')

    <livewire:task-board :organization-id="$organization->id" :project-id="$project->id" />
@endsection
