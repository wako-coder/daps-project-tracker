@extends('layouts.app')

@section('title', __('History of :title', ['title' => $document->title]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('documents.index', [$organization, $project]) }}">{{ __('Documents') }}</a> /
        <a href="{{ route('documents.show', [$organization, $project, $document->id]) }}">{{ $document->title }}</a> /
        {{ __('History') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('History of :title', ['title' => $document->title]) }}</h1>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Version') }}</th><th>{{ __('Saved by') }}</th><th>{{ __('When') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($revisions as $revision)
                        <tr>
                            <td>{{ $revision->version }} @if ($revision->version === $document->version)<span class="badge">{{ __('Current') }}</span>@endif</td>
                            <td>{{ $revision->user?->name ?? __('Deleted user') }}</td>
                            <td class="whitespace-nowrap">{{ \App\Support\Dates::format($revision->created_at, time: true) }}</td>
                            <td class="actions"><a href="{{ route('documents.revision', [$organization, $project, $document->id, $revision->version]) }}">{{ __('View') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $revisions->links('partials.pagination') }}</div>
    </section>
@endsection
