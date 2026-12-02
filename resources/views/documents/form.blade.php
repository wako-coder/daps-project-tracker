@extends('layouts.app')

@section('title', $document->exists ? __('Edit :title', ['title' => $document->title]) : __('New page'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('documents.index', [$organization, $project]) }}">{{ __('Documents') }}</a> /
        {{ $document->exists ? $document->title : __('New page') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ $document->exists ? __('Edit :title', ['title' => $document->title]) : __('New page') }}</h1>

    <section class="card">
        <form method="POST" class="stack"
              action="{{ $document->exists ? route('documents.update', [$organization, $project, $document->id]) : route('documents.store', [$organization, $project]) }}">
            @csrf
            @if ($document->exists)
                @method('PUT')
                {{-- The version this edit started from: a save made from an older version is refused. --}}
                <input type="hidden" name="version" value="{{ old('version', $document->version) }}">
            @endif

            <label>{{ __('Title') }} <input type="text" name="title" value="{{ old('title', $document->title) }}" maxlength="200" required></label>

            @if ($parents->isNotEmpty())
                <label>
                    <span>{{ __('Under the page') }} <span class="muted">{{ __('(optional)') }}</span></span>
                    <select name="parent_id">
                        <option value="">{{ __('Top level') }}</option>
                        @foreach ($parents as $parent)
                            <option value="{{ $parent->id }}" @selected((string) old('parent_id', $document->parent_id) === (string) $parent->id)>{{ $parent->title }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            <label>
                {{ __('Text') }}
                <textarea name="body" rows="20" maxlength="100000" class="font-mono text-sm" aria-describedby="markdown-hint">{{ old('body', $document->body) }}</textarea>
                <small id="markdown-hint" class="muted">{{ __('Markdown: # Heading, **bold**, *italic*, - list, 1. numbered list, [text](https://link), | table |. Write :code-12 to link a task and @Full Name to tell a member.', ['code' => $project->code]) }}</small>
            </label>

            <div class="flex gap-2">
                <button type="submit" class="button">{{ __('Save') }}</button>
                <a class="button button-quiet" href="{{ $document->exists ? route('documents.show', [$organization, $project, $document->id]) : route('documents.index', [$organization, $project]) }}">{{ __('Cancel') }}</a>
            </div>
        </form>
    </section>
@endsection
