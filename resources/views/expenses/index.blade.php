@extends('layouts.app')

@section('title', $project ? __('Expenses').' - '.$project->name : __('Expenses'))

@section('content')
    @php
        $money = \App\Support\Money::class;
        $viewer = auth()->user();
        $canWrite = (bool) $role?->canWrite();
        $canManage = (bool) $role?->canManage();
        $here = $project ? route('expenses.project', [$organization, $project]) : route('expenses.index', $organization);
        $filtered = $filters['status'] || $filters['project'] || $filters['category'] || $filters['from'] || $filters['to'] || $filters['mine'];
        $decides = $queue && $canManage;
        $failedId = (int) session('expense_error_id');
    @endphp

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        @if ($project)
            <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        @endif
        {{ __('Expenses') }}
    </p>

    @if ($project)
        @include('projects.partials.header')
    @endif

    <div class="heading-row">
        <h1>{{ __('Expenses') }}</h1>
        <div class="actions">
            <a class="button button-quiet" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}">{{ __('Export CSV') }}</a>
            @if ($project && $canWrite)
                <a class="button" href="{{ route('expenses.create', [$organization, $project]) }}">{{ __('Add expense') }}</a>
            @endif
        </div>
    </div>

    <nav class="filter" aria-label="{{ __('Expense lists') }}">
        <a href="{{ $here }}" @class(['current' => ! $filtered]) @if (! $filtered) aria-current="page" @endif>{{ __('All expenses') }}</a>
        <a href="{{ $here }}?status=submitted" @class(['current' => $queue]) @if ($queue) aria-current="page" @endif>{{ __('Waiting for approval (:count)', ['count' => $waiting]) }}</a>
        <a href="{{ $here }}?mine=1" @class(['current' => $filters['mine'] && ! $queue])>{{ __('Entered by me') }}</a>
    </nav>

    <section class="card">
        <form method="GET" action="{{ $here }}" class="inline-form mb-4">
            <label>
                {{ __('Status') }}
                <select name="status">
                    <option value="">{{ __('Any') }}</option>
                    @foreach (\App\Enums\ExpenseStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            @unless ($project)
                <label>
                    {{ __('Project') }}
                    <select name="project">
                        <option value="">{{ __('Any') }}</option>
                        @foreach ($projects as $option)
                            <option value="{{ $option->id }}" @selected($filters['project'] === $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endunless
            <label>
                {{ __('Category') }}
                <select name="category">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($filters['category'] === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                {{ __('From') }}
                <input type="date" name="from" value="{{ $filters['from'] }}">
            </label>
            <label>
                {{ __('To') }}
                <input type="date" name="to" value="{{ $filters['to'] }}">
            </label>
            <label class="flex-row items-center gap-2">
                <input type="checkbox" name="mine" value="1" @checked($filters['mine'])>
                {{ __('Entered by me') }}
            </label>
            <button type="submit" class="button button-quiet">{{ __('Filter') }}</button>
            @if ($filtered)
                <a href="{{ $here }}">{{ __('Clear') }}</a>
            @endif
        </form>

        @if ($expenses->isEmpty())
            <p class="empty">
                @if ($queue)
                    {{ __('Nothing is waiting for approval.') }}
                @elseif ($filtered)
                    {{ __('No expenses match this filter.') }}
                @else
                    {{ __('No expenses entered yet.') }}
                @endif
            </p>
        @else
            {{-- Of everything the filter matches, not only of this page. --}}
            <dl class="stats" id="expense-totals">
                <div>
                    <dt>{{ __('Total listed') }} <small>{{ __('(entries: :count)', ['count' => $entries]) }}</small></dt>
                    <dd @class(['danger' => $totalSantim < 0])>{{ $money::format($totalSantim) }}</dd>
                </div>
                <div>
                    <dt>{{ __('Spent') }} <small>{{ __('(approved and paid)') }}</small></dt>
                    <dd @class(['danger' => $spentSantim < 0])>{{ $money::format($spentSantim) }}</dd>
                </div>
            </dl>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            @unless ($project)
                                <th>{{ __('Project') }}</th>
                            @endunless
                            <th>{{ __('Category') }}</th>
                            <th>{{ __('Vendor') }}</th>
                            <th>{{ __('Entered by') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="num">{{ __('Amount') }}</th>
                            @if ($decides)
                                <th>{{ __('Receipt') }}</th>
                                <th>{{ __('Decision') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expenses as $expense)
                            <tr id="expense-{{ $expense->id }}">
                                <td class="whitespace-nowrap">
                                    <a href="{{ route('expenses.show', [$organization, $expense]) }}">{{ \App\Support\Dates::format($expense->spent_on) }}</a>
                                </td>
                                @unless ($project)
                                    <td>
                                        @if ($expense->project)
                                            <a href="{{ route('expenses.project', [$organization, $expense->project]) }}">{{ $expense->project->name }}</a>
                                        @endif
                                    </td>
                                @endunless
                                <td>{{ $expense->category?->name }}</td>
                                <td>
                                    {{ $expense->vendor ?? '—' }}
                                    @if ($expense->isCorrection())
                                        <a class="badge" href="{{ route('expenses.show', [$organization, $expense->corrects_id]) }}">{{ __('Correction of #:id', ['id' => $expense->corrects_id]) }}</a>
                                    @endif
                                </td>
                                <td>{{ $expense->creator?->name ?? __('Deleted user') }}</td>
                                <td>@include('expenses.partials.status', ['status' => $expense->status])</td>
                                <td @class(['num', 'danger' => $expense->amount_santim < 0])>{{ $money::format($expense->amount_santim) }}</td>
                                @if ($decides)
                                    <td>
                                        @forelse ($expense->attachments as $receipt)
                                            <a class="block break-all" href="{{ route('attachments.show', [$organization, $receipt]) }}" download>{{ $receipt->original_name }}</a>
                                        @empty
                                            <span class="muted">{{ __('No receipt') }}</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        <div class="flex flex-col gap-2">
                                            <form method="POST" action="{{ route('expenses.approve', [$organization, $expense]) }}">
                                                @csrf
                                                <button type="submit" class="button">{{ __('Approve') }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('expenses.reject', [$organization, $expense]) }}" class="flex items-center gap-2">
                                                @csrf
                                                <label class="sr-only" for="reason-{{ $expense->id }}">{{ __('Reason for rejecting') }}</label>
                                                <input type="text" name="rejection_reason" id="reason-{{ $expense->id }}" required maxlength="500" class="w-40"
                                                       placeholder="{{ __('Reason for rejecting') }}"
                                                       value="{{ $failedId === $expense->id ? old('rejection_reason') : '' }}">
                                                <button type="submit" class="button button-danger">{{ __('Reject') }}</button>
                                            </form>
                                            @if ($failedId === $expense->id && $errors->any())
                                                <small class="danger" role="alert">{{ $errors->first() }}</small>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $expenses->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
