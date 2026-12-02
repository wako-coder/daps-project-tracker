{{--
    Money spent (approved expenses) and money waiting for approval, as two
    segments of the project's budget. Expects a $project loaded through
    Project::withCostTotals(). Two warnings that are easy to confuse are worded
    differently: "over budget" (money spent) and "planned work exceeds budget"
    (task estimates).
--}}
@php($budgetBar = new \App\Support\Budget\BudgetBar((int) $project->budget_santim, $project->spent(), $project->pending()))

<div class="bar flex {{ $budgetBar->overspent ? 'bar-over' : '' }}"
     role="img"
     aria-label="{{ __(':percent% of budget spent', ['percent' => $budgetBar->percent]) }}{{ $budgetBar->pending > 0 ? ', '.__(':percent% waiting for approval', ['percent' => $budgetBar->pendingPercent]) : '' }}">
    <span class="shrink-0" data-segment="spent" style="width: {{ $budgetBar->spentWidth }}%"></span>
    @if ($budgetBar->pendingWidth > 0)
        <span class="shrink-0 opacity-40" data-segment="pending" style="width: {{ $budgetBar->pendingWidth }}%"></span>
    @endif
</div>
<small class="muted">
    {{ __(':percent% spent', ['percent' => $budgetBar->percent]) }}
    @if ($budgetBar->pending > 0)
        · {{ __(':amount waiting', ['amount' => \App\Support\Money::format($budgetBar->pending)]) }}
    @endif
    @if ($budgetBar->overspent)
        · <strong class="danger">{{ __('over budget') }}</strong>
    @endif
    @if ($project->isOverBudget())
        · <span class="danger">{{ __('planned work exceeds budget') }}</span>
    @endif
</small>
