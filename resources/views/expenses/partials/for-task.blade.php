{{--
    The expenses recorded against a task. Included by the task page.
    Expects: $organization, $project, $task, $role. Loads the expenses itself.
--}}
@php
    $role ??= auth()->user()->roleIn($organization);
    $taskExpenses = \App\Models\Expense::query()
        ->where('project_id', $project->getKey())
        ->where('task_id', $task->getKey())
        ->orderByDesc('spent_on')->orderByDesc('id')
        ->limit(100)->get();
    // Approved and paid, corrections included: the money really spent on this task.
    $taskSpentSantim = (int) \App\Models\Expense::query()
        ->where('project_id', $project->getKey())
        ->where('task_id', $task->getKey())
        ->spent()->sum('amount_santim');
@endphp

<section class="card" id="expenses">
    <div class="heading-row">
        <h2 class="m-0">{{ __('Expenses') }}</h2>
        @if ($role?->canWrite() && Route::has('expenses.create'))
            <a class="button button-quiet" href="{{ route('expenses.create', [$organization, $project, 'task' => $task->id]) }}">{{ __('Add expense') }}</a>
        @endif
    </div>

    @if ($taskExpenses->isEmpty())
        <p class="empty">{{ __('No expenses recorded against this task.') }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Vendor') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th class="num">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($taskExpenses as $taskExpense)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('expenses.show', [$organization, $taskExpense]) }}">{{ \App\Support\Dates::format($taskExpense->spent_on) }}</a></td>
                            <td>
                                {{ $taskExpense->vendor ?? '—' }}
                                @if ($taskExpense->isCorrection())
                                    <x-badge>{{ __('Correction') }}</x-badge>
                                @endif
                            </td>
                            <td>@include('expenses.partials.status', ['status' => $taskExpense->status])</td>
                            <td @class(['num', 'danger' => $taskExpense->amount_santim < 0])>{{ \App\Support\Money::format($taskExpense->amount_santim) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="3">{{ __('Spent') }} <small>{{ __('(approved and paid)') }}</small></th>
                        <td class="num font-bold" id="task-spent">{{ \App\Support\Money::format($taskSpentSantim) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>
