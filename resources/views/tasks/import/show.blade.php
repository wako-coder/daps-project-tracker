@extends('layouts.app')

@section('title', __('Import tasks into :project', ['project' => $project->name]))

@section('content')
    @if (in_array($import->status, ['queued', 'running'], true))
        @push('head')<meta http-equiv="refresh" content="3">@endpush
    @endif

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('imports.create', [$organization, $project]) }}">{{ __('Import tasks') }}</a> /
        {{ $import->original_name }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Import :file', ['file' => $import->original_name]) }}</h1>

    @switch($import->status)
        @case('queued')
        @case('running')
            <section class="card">
                <p><strong>{{ __('Importing :rows rows…', ['rows' => $import->rows]) }}</strong></p>
                <p class="muted text-sm">{{ __('This page updates by itself. You can leave it; the import carries on.') }}</p>
            </section>
            @break

        @case('done')
            <section class="card">
                <p class="notice">{{ trans_choice('{1} :count task was added to the project.|[2,*] :count tasks were added to the project.', $import->created_tasks) }}</p>
                @if ($import->result['labels'] ?? [])
                    <p>{{ __('New labels: :labels', ['labels' => implode(', ', $import->result['labels'])]) }}</p>
                @endif
                @include('tasks.import.problems', ['title' => __('Notes'), 'problems' => $import->result['notes'] ?? []])
                <p><a class="button" href="{{ route('projects.show', [$organization, $project]) }}">{{ __('See the tasks') }}</a></p>
            </section>
            @break

        @case('failed')
            <section class="card">
                <p class="notice notice-error">{{ __('Nothing was added.') }}</p>
                @include('tasks.import.problems', ['title' => __('Problems'), 'problems' => $import->result['errors'] ?? []])
                <p><a class="button" href="{{ route('imports.create', [$organization, $project]) }}">{{ __('Upload again') }}</a></p>
            </section>
            @break

        @default
            <section class="card">
                <h2>{{ __('1. Which column is which?') }}</h2>
                <p class="muted text-sm">{{ __(':rows rows found. Columns with known names have been matched; check them and match the rest, or leave a column out.', ['rows' => $import->rows]) }}</p>

                <form method="POST" action="{{ route('imports.update', [$organization, $project, $import->id]) }}" class="stack">
                    @csrf
                    @method('PUT')
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>{{ __('Column in the file') }}</th><th>{{ __('First values') }}</th><th>{{ __('Put into') }}</th></tr></thead>
                            <tbody>
                                @foreach ($headers as $column => $header)
                                    <tr>
                                        <td><strong>{{ $header ?: __('(no name)') }}</strong></td>
                                        <td class="muted text-sm">{{ collect($samples)->pluck($column)->filter()->map(fn ($v) => Str::limit($v, 40))->implode(' · ') }}</td>
                                        <td>
                                            <select name="mapping[{{ $column }}]" aria-label="{{ __('Put :column into', ['column' => $header]) }}">
                                                <option value="">{{ __('Leave out') }}</option>
                                                @foreach ($targets as $value => $text)
                                                    <option value="{{ $value }}" @selected(($import->mapping[$column] ?? null) === $value)>{{ $text }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <fieldset class="m-0 border-0 p-0">
                        <legend class="text-sm font-semibold">{{ __('Dates like 03/04/2027 mean') }}</legend>
                        <label class="inline-flex flex-row items-center gap-2 font-normal"><input type="radio" name="date_order" value="dmy" @checked($import->date_order === 'dmy')> {{ __('3 April (day first)') }}</label>
                        <label class="ml-4 inline-flex flex-row items-center gap-2 font-normal"><input type="radio" name="date_order" value="mdy" @checked($import->date_order === 'mdy')> {{ __('4 March (month first)') }}</label>
                    </fieldset>
                    <div><button type="submit" class="button button-quiet">{{ __('Check the file') }}</button></div>
                </form>
            </section>

            @if ($checked)
                <section class="card">
                    <h2>{{ __('2. Check') }}</h2>
                    @if ($checked['errors'])
                        <p class="notice notice-error">{{ __('Some rows cannot be imported as they are. Fix them in the file and upload it again, or change the columns above.') }}</p>
                        @include('tasks.import.problems', ['title' => __('Problems'), 'problems' => $checked['errors']])
                    @else
                        <p class="notice">{{ trans_choice('{1} :count task is ready to be added.|[2,*] :count tasks are ready to be added.', count($checked['tasks'])) }}</p>
                    @endif
                    @include('tasks.import.problems', ['title' => __('Notes'), 'problems' => $checked['notes']])

                    <h3>{{ __('First rows') }}</h3>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>{{ __('Line') }}</th><th>{{ __('Title') }}</th><th>{{ __('Status') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Start date') }}</th><th>{{ __('Due date') }}</th><th>{{ __('Labels') }}</th></tr></thead>
                            <tbody>
                                @foreach (array_slice($checked['tasks'], 0, 20) as $row)
                                    <tr>
                                        <td class="muted">{{ $row['line'] }}</td>
                                        <td>{{ $row['title'] ?: '—' }}</td>
                                        <td>{{ $row['status']->label() }}</td>
                                        <td>{{ $row['priority']->label() }}</td>
                                        <td class="whitespace-nowrap">{{ \App\Support\Dates::format($row['start_date']) }}</td>
                                        <td class="whitespace-nowrap">{{ \App\Support\Dates::format($row['due_date']) }}</td>
                                        <td>{{ implode(', ', $row['labels']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @unless ($checked['errors'])
                        <form method="POST" action="{{ route('imports.confirm', [$organization, $project, $import->id]) }}" class="mt-4">
                            @csrf
                            <button type="submit" class="button">{{ trans_choice('{1} Add :count task|[2,*] Add :count tasks', count($checked['tasks'])) }}</button>
                        </form>
                    @endunless
                </section>
            @endif
    @endswitch
@endsection
