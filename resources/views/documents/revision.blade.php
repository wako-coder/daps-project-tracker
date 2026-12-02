@extends('layouts.app')

@section('title', __(':title, version :version', ['title' => $revision->title, 'version' => $revision->version]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('documents.show', [$organization, $project, $document->id]) }}">{{ $document->title }}</a> /
        <a href="{{ route('documents.history', [$organization, $project, $document->id]) }}">{{ __('History') }}</a> /
        {{ __('Version :version', ['version' => $revision->version]) }}
    </p>

    @include('projects.partials.header')

    <h1>{{ $revision->title }}</h1>
    <p class="notice">{{ __('This is version :version of :current, saved on :date.', ['version' => $revision->version, 'current' => $document->version, 'date' => \App\Support\Dates::format($revision->created_at, time: true)]) }}</p>

    <article class="card prose-doc">{{ $html }}</article>

    @if ($role->canWrite() && $revision->version !== $document->version)
        <form method="POST" action="{{ route('documents.restore', [$organization, $project, $document->id, $revision->version]) }}">
            @csrf
            <button type="submit" class="button">{{ __('Bring this version back') }}</button>
        </form>
    @endif
@endsection
