{{-- A short list of first steps, shown to managers until every step is done. --}}
@php($steps = \App\Support\Organizations\Onboarding::checklist($organization))

@if (($role ?? null)?->canManage() && collect($steps)->contains('done', false))
    @php($labels = [
        'invite' => [__('Invite a colleague'), __('Add the people who record expenses and the ones who approve them.'), route('organizations.show', $organization).'#members'],
        'project' => [__('Create your first project'), __('Start empty, or from a template with its milestones and tasks.'), route('projects.create', $organization)],
        'budget' => [__('Set its budget by category'), __('Labour, materials, transport or your own headings.'), route('projects.index', $organization)],
        'expense' => [__('Record an expense'), __('With its receipt, for a manager to approve.'), route('projects.index', $organization)],
    ])
    @php($done = collect($steps)->where('done', true)->count())

    <section class="card" aria-labelledby="getting-started">
        <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="getting-started" class="mb-0">{{ __('Getting started') }}</h2>
            <span class="muted text-sm">{{ __(':done of :total done', ['done' => $done, 'total' => count($steps)]) }}</span>
        </div>
        <p class="muted text-sm">{{ __('Finish these and Hojiko shows where your money stands.') }}</p>

        <ul class="steps-list">
            @foreach ($steps as $step)
                @php([$title, $hint, $url] = $labels[$step['key']])
                <li @class(['step-done' => $step['done']])>
                    <span class="step-mark" aria-hidden="true">
                        @if ($step['done'])
                            <svg width="14" height="14" viewBox="0 0 16 16"><path d="M3 8.5l3.2 3L13 4.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        @endif
                    </span>
                    <span class="min-w-0">
                        @if ($step['done'])
                            <strong>{{ $title }}</strong> <span class="sr-only">({{ __('Done') }})</span>
                        @else
                            <a href="{{ $url }}" class="font-semibold">{{ $title }}</a> <span class="sr-only">({{ __('To do') }})</span>
                        @endif
                        <small class="muted block">{{ $hint }}</small>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
