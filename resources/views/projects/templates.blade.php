@extends('layouts.app')

@section('title', __('Project templates'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        {{ __('Templates') }}
    </p>

    <h1>{{ __('Project templates') }}</h1>

    <section class="card">
        <h2>{{ __('Your templates') }}</h2>
        <p class="muted text-sm">{{ __('Save a project as a template from its page. Choose a template when you create a new project.') }}</p>

        @if ($templates->isEmpty())
            <p class="empty">{{ __('No templates saved yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Template') }}</th><th class="num">{{ __('Tasks') }}</th><th>{{ __('Saved') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($templates as $template)
                            <tr>
                                <td class="wrap"><strong>{{ $template->name }}</strong>@if ($template->description)<br><span class="muted text-sm">{{ $template->description }}</span>@endif</td>
                                <td class="num">{{ count($template->payload['tasks'] ?? []) }}</td>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($template->created_at) }}</td>
                                <td class="actions">
                                    @if ($role->canManage())
                                        <form method="POST" action="{{ route('templates.destroy', [$organization, $template->id]) }}"
                                              onsubmit="return confirm(@js(__('Delete this template? Projects made from it stay as they are.')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Built-in templates') }}</h2>
        <ul>
            @foreach ($builtIn as $template)
                <li><strong>{{ $template['name'] }}</strong> — {{ $template['description'] }} <span class="muted">({{ trans_choice('{1} :count task|[2,*] :count tasks', $template['tasks']) }})</span></li>
            @endforeach
        </ul>
        <p><a class="button" href="{{ route('projects.create', $organization) }}">{{ __('New project') }}</a></p>
    </section>
@endsection
