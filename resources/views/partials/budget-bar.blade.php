{{-- Spent (done tasks) as a share of the project's budget. --}}
<div class="bar {{ $project->isOverBudget() ? 'bar-over' : '' }}"
     role="img"
     aria-label="{{ __(':percent% of budget spent', ['percent' => $project->spentPercent()]) }}">
    <span style="width: {{ $project->spentPercent() }}%"></span>
</div>
<small class="muted">
    {{ __(':percent% spent', ['percent' => $project->spentPercent()]) }}
    @if ($project->isOverBudget())
        · <span class="danger">{{ __('planned work exceeds budget') }}</span>
    @endif
</small>
