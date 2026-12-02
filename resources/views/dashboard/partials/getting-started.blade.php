{{-- A short list of first steps, shown to managers until every step is done. --}}
@php($steps = \App\Support\Organizations\Onboarding::checklist($organization))

@if (($role ?? null)?->canManage() && collect($steps)->contains('done', false))
    @php($labels = [
        'invite' => [__('Invite a colleague'), route('organizations.show', $organization).'#members'],
        'project' => [__('Create your first project'), route('projects.create', $organization)],
        'budget' => [__('Set its budget by category'), route('projects.index', $organization)],
        'expense' => [__('Record an expense'), route('projects.index', $organization)],
    ])

    <section class="card" aria-labelledby="getting-started">
        <h2 id="getting-started">{{ __('Getting started') }}</h2>

        <ul class="m-0 flex list-none flex-col gap-2 p-0">
            @foreach ($steps as $step)
                <li class="flex items-center gap-2">
                    <span class="badge {{ $step['done'] ? 'badge-done' : '' }}">{{ $step['done'] ? __('Done') : __('To do') }}</span>
                    @if ($step['done'])
                        <span class="muted">{{ $labels[$step['key']][0] }}</span>
                    @else
                        <a href="{{ $labels[$step['key']][1] }}">{{ $labels[$step['key']][0] }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
