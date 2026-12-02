@extends('layouts.app')

@section('title', $document->title)

@section('content')
    <p class="crumbs">
        <a href="{{ route('shared.index') }}">{{ __('Shared with me') }}</a> /
        <a href="{{ route('shared.show', $project->id) }}">{{ $project->name }}</a> /
        {{ $document->title }}
    </p>

    <h1>{{ $document->title }}</h1>
    <article class="card prose-doc">
        @if (trim((string) $document->body) === '')
            <p class="empty">{{ __('This page is empty.') }}</p>
        @else
            {{ $html }}
        @endif
    </article>
@endsection
