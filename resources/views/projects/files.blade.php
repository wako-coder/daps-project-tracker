@extends('layouts.app')

@section('title', __('Files').' - '.$project->name)

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Files') }}
    </p>

    @include('projects.partials.header')

    <div class="heading-row">
        <h1>{{ __('Files') }}</h1>
    </div>

    <section class="card">
        @if ($attachments->isEmpty())
            <p class="empty">{{ __('No files in this project yet. Files are added on a task.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('File') }}</th>
                            <th>{{ __('Task') }}</th>
                            <th class="num">{{ __('Size') }}</th>
                            <th>{{ __('Uploaded by') }}</th>
                            <th>{{ __('Date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attachments as $attachment)
                            @php($task = $attachment->attachable instanceof \App\Models\Task ? $attachment->attachable->setRelation('project', $project) : null)
                            <tr>
                                <td><a class="break-all" href="{{ route('attachments.show', [$organization, $attachment]) }}" download>{{ $attachment->original_name }}</a></td>
                                <td>
                                    @if ($task)
                                        <a href="{{ \App\Support\Tasks\TaskPage::url($organization, $project, $task, 'files') }}">{{ $task->reference() }}</a>
                                        {{ $task->title }}
                                    @endif
                                </td>
                                <td class="num whitespace-nowrap">{{ \App\Support\Collaboration\AttachmentStore::readableSize($attachment->size_bytes) }}</td>
                                <td>{{ $attachment->uploader?->name ?? __('Deleted user') }}</td>
                                <td class="whitespace-nowrap"><time datetime="{{ $attachment->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($attachment->created_at->timezone(auth()->user()->timezone), time: true) }}</time></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $attachments->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
