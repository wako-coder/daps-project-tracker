{{-- The money figures of one project, with one bar: spent and waiting for approval against the budget. Expects $project. --}}
@php($figures = \App\Support\Budget\BudgetFigures::forProject($project))
@php($budgetBar = new \App\Support\Budget\BudgetBar($figures->budget, $figures->actual, $figures->pending))
@php($money = \App\Support\Money::class)

<dl class="stats">
    <div>
        <dt>{{ __('Budget') }}</dt>
        <dd>{{ $money::format($figures->budget) }}</dd>
    </div>
    <div>
        <dt>{{ __('Spent') }} <small>{{ __('(approved expenses)') }}</small></dt>
        <dd data-figure="spent">{{ $money::format($figures->actual) }}</dd>
    </div>
    <div>
        <dt>{{ __('Waiting for approval') }}</dt>
        <dd data-figure="pending">{{ $money::format($figures->pending) }}</dd>
    </div>
    <div>
        <dt>{{ __('Remaining') }}</dt>
        <dd data-figure="remaining" class="{{ $figures->remaining() < 0 ? 'danger' : '' }}">{{ $money::format($figures->remaining()) }}</dd>
    </div>
    <div>
        <dt>{{ __('Planned') }} <small>{{ __('(all tasks)') }}</small></dt>
        <dd data-figure="planned" class="{{ $figures->planned > $figures->budget ? 'danger' : '' }}">{{ $money::format($figures->planned) }}</dd>
        @if ($figures->planned > $figures->budget)
            <small class="danger">{{ __('planned work exceeds budget') }}</small>
        @endif
    </div>
    <div>
        <dt>{{ __('Forecast') }} <small>{{ __('(spent + tasks not yet done)') }}</small></dt>
        <dd data-figure="forecast" class="{{ $figures->forecast() > $figures->budget ? 'danger' : '' }}">{{ $money::format($figures->forecast()) }}</dd>
        @if ($figures->forecast() > $figures->budget)
            <small class="danger">{{ __('forecast above budget') }}</small>
        @endif
    </div>
</dl>

<div class="bar flex {{ $budgetBar->overspent ? 'bar-over' : '' }}"
     role="img"
     aria-label="{{ __(':percent% of budget spent', ['percent' => $budgetBar->percent]) }}{{ $budgetBar->pending > 0 ? ', '.__(':percent% waiting for approval', ['percent' => $budgetBar->pendingPercent]) : '' }}">
    <span class="shrink-0" data-segment="spent" style="width: {{ $budgetBar->spentWidth }}%"></span>
    @if ($budgetBar->pendingWidth > 0)
        <span class="shrink-0 opacity-40" data-segment="pending" style="width: {{ $budgetBar->pendingWidth }}%"></span>
    @endif
</div>
<small class="muted">
    {{ __(':percent% used', ['percent' => $budgetBar->percent]) }}
    @if ($budgetBar->pending > 0)
        · {{ __(':percent% waiting for approval', ['percent' => $budgetBar->pendingPercent]) }}
    @endif
    @if ($budgetBar->overspent)
        · <strong class="danger">{{ __('over budget') }}</strong>
    @endif
</small>
