{{--
    The top of every project page: the project's name and its sections as tabs.
    Expects $organization and $project. On the overview pass 'heading' => true:
    the name is then the page's h1; elsewhere each page has its own h1.
--}}
@php
    $plan = \App\Support\Billing\PlanLimits::for($organization);
    $tabs = array_values(array_filter([
        ['projects.show', __('Overview'), ['projects.show']],
        ['tasks.board', __('Board'), ['tasks.board']],
        ['tasks.calendar', __('Calendar'), ['tasks.calendar']],
        ['tasks.timeline', __('Timeline'), ['tasks.timeline']],
        Route::has('budget.show') ? ['budget.show', __('Budget'), ['budget.*']] : null,
        Route::has('expenses.project') ? ['expenses.project', __('Expenses'), ['expenses.project', 'expenses.create', 'expenses.edit', 'expenses.show']] : null,
        $plan->allows('documents') ? ['documents.index', __('Documents'), ['documents.*']] : null,
        ['risks.index', __('Risks'), ['risks.*']],
        ['time.project', __('Time'), ['time.project']],
        ['projects.files', __('Files'), ['projects.files']],
        ['projects.settings', __('Settings'), ['projects.settings', 'projects.edit', 'custom-fields.*', 'automations.*', 'intake.*', 'guests.*', 'imports.*']],
    ]));
    $badge = ['active' => 'ok', 'completed' => 'strong'][$project->status->value] ?? null;
@endphp

<div class="mb-5">
    @if ($heading ?? false)
        <h1 class="mb-2">
            {{ $project->name }}
            <code class="font-sans text-base font-normal text-muted">{{ $project->code }}</code>
            <x-badge :tone="$badge">{{ $project->status->label() }}</x-badge>
        </h1>
    @else
        <p class="project-title">
            <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a>
            <code class="font-sans text-sm font-normal text-muted">{{ $project->code }}</code>
            <x-badge :tone="$badge">{{ $project->status->label() }}</x-badge>
        </p>
    @endif

    <nav class="tabs" aria-label="{{ __('Project sections') }}">
        @foreach ($tabs as [$name, $text, $patterns])
            @php($current = request()->routeIs(...$patterns))
            <a href="{{ route($name, [$organization, $project]) }}" @if ($current) aria-current="page" @endif>{{ $text }}</a>
        @endforeach
    </nav>
</div>
