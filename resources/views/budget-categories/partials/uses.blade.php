{{-- How many budget lines and expenses use a category. --}}
@php($lines = (int) ($lineCounts[$category->id] ?? 0))
@php($expenses = (int) ($expenseCounts[$category->id] ?? 0))
{{ trans_choice('{0} In no budget|{1} In :count budget|[2,*] In :count budgets', $lines, ['count' => $lines]) }}
· {{ trans_choice('{0} No expenses|{1} :count expense|[2,*] :count expenses', $expenses, ['count' => $expenses]) }}
