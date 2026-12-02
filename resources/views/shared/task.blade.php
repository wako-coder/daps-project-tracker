@extends('layouts.app')

@section('title', $task->reference().' '.$task->title)

@section('content')
    <p class="crumbs">
        <a href="{{ route('shared.index') }}">{{ __('Shared with me') }}</a> /
        <a href="{{ route('shared.show', $project->id) }}">{{ $project->name }}</a> /
        {{ $task->reference() }}
    </p>

    <h1><span class="muted">{{ $task->reference() }}</span> {{ $task->title }}</h1>

    <section class="card">
        <dl class="stats">
            <div><dt>{{ __('Status') }}</dt><dd class="text-base"><span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span></dd></div>
            <div><dt>{{ __('Assignee') }}</dt><dd class="text-base">{{ $task->assignee?->name ?? '—' }}</dd></div>
            <div><dt>{{ __('Start date') }}</dt><dd class="text-base">{{ \App\Support\Dates::format($task->start_date) }}</dd></div>
            <div><dt>{{ __('Due date') }}</dt><dd class="text-base">@include('tasks.partials.due', ['task' => $task])</dd></div>
            <div><dt>{{ __('Milestone') }}</dt><dd class="text-base">{{ $task->milestone?->name ?? '—' }}</dd></div>
        </dl>
        @if ($task->description)
            <p class="whitespace-pre-line break-words">{{ $task->description }}</p>
        @endif
        @if ($task->subtasks->isNotEmpty())
            <h3>{{ __('Subtasks') }}</h3>
            <ul>
                @foreach ($task->subtasks as $subtask)
                    <li>{{ $subtask->status->value === 'done' ? '✓' : '○' }} <a href="{{ route('shared.task', [$project->id, $subtask->id]) }}">{{ $subtask->title }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Files') }}</h2>
        @if ($attachments->isEmpty())
            <p class="empty">{{ __('No files attached yet.') }}</p>
        @else
            <ul>
                @foreach ($attachments as $attachment)
                    <li>
                        @if ($attachment->url)
                            <a class="break-all" href="{{ $attachment->url }}" target="_blank" rel="noopener noreferrer">{{ $attachment->original_name }} ↗</a>
                        @else
                            <a class="break-all" href="{{ route('shared.file', [$project->id, $attachment->id]) }}" download>{{ $attachment->original_name }}</a>
                            <span class="muted text-sm">· {{ \App\Support\Collaboration\AttachmentStore::readableSize($attachment->size_bytes) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Comments') }}</h2>
        @if ($comments->isEmpty())
            <p class="empty">{{ __('No comments yet.') }}</p>
        @else
            <ul class="m-0 flex list-none flex-col gap-3 p-0">
                @foreach ($comments as $comment)
                    <li class="border-b border-line pb-3 last:border-b-0">
                        <strong>{{ $comment->author?->name ?? __('Deleted user') }}</strong>
                        <time class="muted text-sm" datetime="{{ $comment->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($comment->created_at, time: true) }}</time>
                        <p class="m-0 whitespace-pre-line break-words">{{ $comment->body }}</p>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($guest->can_comment)
            <form method="POST" action="{{ route('shared.comment', [$project->id, $task->id]) }}" class="stack mt-4">
                @csrf
                <label>{{ __('Add a comment') }} <textarea name="body" rows="3" maxlength="5000" required>{{ old('body') }}</textarea></label>
                <div><button type="submit" class="button">{{ __('Comment') }}</button></div>
            </form>
        @endif
    </section>
@endsection
