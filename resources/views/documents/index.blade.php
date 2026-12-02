@extends('layouts.app')

@section('title', __('Documents of :project', ['project' => $project->name]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Documents') }}
    </p>

    @include('projects.partials.header')

    <div class="heading-row">
        <h1>{{ __('Documents') }}</h1>
        @if ($role->canWrite())
            <div class="actions"><a class="button" href="{{ route('documents.create', [$organization, $project]) }}">{{ __('New page') }}</a></div>
        @endif
    </div>

    <section class="card">
        <p class="muted text-sm">{{ __('Meeting minutes, specifications and procedures, kept beside the tasks. Every saved version is kept.') }}</p>

        @if ($documents->isEmpty())
            <p class="empty">{{ __('No pages yet.') }}</p>
        @else
            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                @foreach ($documents as $document)
                    <li>
                        <a href="{{ route('documents.show', [$organization, $project, $document->id]) }}"><strong>{{ $document->title }}</strong></a>
                        <span class="muted text-sm">· {{ __(':name, :date', ['name' => $document->editor?->name ?? __('Deleted user'), 'date' => \App\Support\Dates::format($document->updated_at)]) }}</span>
                        @if ($document->children->isNotEmpty())
                            <ul class="mt-1">
                                @foreach ($document->children as $child)
                                    <li><a href="{{ route('documents.show', [$organization, $project, $child->id]) }}">{{ $child->title }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
