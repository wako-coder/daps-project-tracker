@extends('layouts.app')

@section('title', __('Import tasks into :project', ['project' => $project->name]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Import tasks') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Import tasks') }}</h1>

    <section class="card">
        <p>{{ __('Bring in a task list from Excel, Google Sheets, Asana, Trello or Jira as a CSV file. You will see what will be added before anything is saved.') }}</p>
        <ul class="muted text-sm">
            <li>{{ __('The first row must hold the column names, e.g. Title, Assignee, Due date.') }}</li>
            <li>{{ __('Up to :rows rows and 5 MB.', ['rows' => number_format(\App\Support\Tasks\TaskImporter::MAX_ROWS)]) }}</li>
            <li>{{ __('In Excel: File → Save as → CSV UTF-8. In Google Sheets: File → Download → CSV.') }}</li>
        </ul>

        <form method="POST" action="{{ route('imports.store', [$organization, $project]) }}" enctype="multipart/form-data" class="inline-form">
            @csrf
            <label>{{ __('CSV file') }} <input type="file" name="file" accept=".csv,text/csv" required></label>
            <button type="submit" class="button">{{ __('Upload') }}</button>
        </form>
    </section>

    @if ($recent->isNotEmpty())
        <section class="card">
            <h2>{{ __('Recent imports') }}</h2>
            <ul>
                @foreach ($recent as $import)
                    <li>
                        <a href="{{ route('imports.show', [$organization, $project, $import->id]) }}">{{ $import->original_name }}</a>
                        <span class="muted">· {{ \App\Support\Dates::format($import->created_at, time: true) }} · {{ ['mapping' => __('not started'), 'queued' => __('importing'), 'running' => __('importing'), 'done' => __('done'), 'failed' => __('nothing added')][$import->status] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
