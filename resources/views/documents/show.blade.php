@extends('layouts.app')

@section('title', $document->title)

@section('content')
    <p class="crumbs">
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('documents.index', [$organization, $project]) }}">{{ __('Documents') }}</a> /
        @if ($document->parent)
            <a href="{{ route('documents.show', [$organization, $project, $document->parent->id]) }}">{{ $document->parent->title }}</a> /
        @endif
        {{ $document->title }}
    </p>

    @include('projects.partials.header')

    <div class="heading-row">
        <h1>{{ $document->title }}</h1>
        <div class="actions">
            @if ($role->canWrite())
                <a class="button" href="{{ route('documents.edit', [$organization, $project, $document->id]) }}">{{ __('Edit') }}</a>
                @unless ($document->parent_id)
                    <a class="button button-quiet" href="{{ route('documents.create', [$organization, $project, 'parent' => $document->id]) }}">{{ __('Add a page under this one') }}</a>
                @endunless
            @endif
            <a class="button button-quiet" href="{{ route('documents.history', [$organization, $project, $document->id]) }}">{{ __('History') }}</a>
        </div>
    </div>

    <p class="muted text-sm">{{ __('Version :version, saved by :name on :date', ['version' => $document->version, 'name' => $document->editor?->name ?? __('Deleted user'), 'date' => \App\Support\Dates::format($document->updated_at, time: true)]) }}</p>

    <article class="card prose-doc">
        @if (trim((string) $document->body) === '')
            <p class="empty">{{ __('This page is empty.') }}</p>
        @else
            {{ $html }}
        @endif
    </article>

    @if ($document->children->isNotEmpty())
        <section class="card">
            <h2>{{ __('Pages under this one') }}</h2>
            <ul>
                @foreach ($document->children as $child)
                    <li><a href="{{ route('documents.show', [$organization, $project, $child->id]) }}">{{ $child->title }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($role->canWrite() && ($role->canManage() || $document->created_by === auth()->id()))
        <form method="POST" action="{{ route('documents.destroy', [$organization, $project, $document->id]) }}"
              onsubmit="return confirm(@js(__('Delete this page and its history? Pages under it move to the top level.')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="link-button danger">{{ __('Delete page') }}</button>
        </form>
    @endif
@endsection
