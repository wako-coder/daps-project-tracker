@extends('layouts.app')

@section('title', __('Expense #:id', ['id' => $expense->id]))

@section('content')
    @php
        $money = \App\Support\Money::class;
        $viewer = auth()->user();
        $zone = $viewer->timezone;
        $canWrite = (bool) $role?->canWrite();
        $canManage = (bool) $role?->canManage();
        // The person who entered it, while it is a draft or rejected.
        $mine = $canWrite && $viewer->can('update', $expense);
        $status = $expense->status;
        $isCorrection = $expense->isCorrection();
        $canApprove = $canManage && $status === \App\Enums\ExpenseStatus::Submitted;
        $canPay = $canManage && $status === \App\Enums\ExpenseStatus::Approved && ! $isCorrection;
        $canCorrect = $canManage && $status->countsAsSpent() && ! $isCorrection;
        $when = fn ($time) => \App\Support\Dates::format($time?->timezone($zone), time: true);
    @endphp

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('expenses.project', [$organization, $project]) }}">{{ __('Expenses') }}</a> /
        #{{ $expense->id }}
    </p>

    @if ($project ?? null)
        @include('projects.partials.header')
    @endif

    <div class="heading-row">
        <h1>
            {{ $expense->vendor ?? __('Expense #:id', ['id' => $expense->id]) }}
            @include('expenses.partials.status', ['status' => $status])
            @if ($isCorrection)
                <x-badge>{{ __('Correction') }}</x-badge>
            @endif
        </h1>

        @if ($mine)
            <div class="actions">
                <a class="button button-quiet" href="{{ route('expenses.edit', [$organization, $project, $expense]) }}">{{ __('Edit') }}</a>
                <form method="POST" action="{{ route('expenses.destroy', [$organization, $expense]) }}"
                      onsubmit="return confirm(@js(__('Delete this expense and its receipts?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                </form>
            </div>
        @endif
    </div>

    @if ($isCorrection && $expense->corrects)
        <p class="notice">
            {{ __('This entry corrects') }}
            <a href="{{ route('expenses.show', [$organization, $expense->corrects]) }}">{{ __('expense #:id', ['id' => $expense->corrects_id]) }}</a>.
        </p>
    @endif

    @if ($status === \App\Enums\ExpenseStatus::Rejected)
        <p class="notice notice-error" id="rejection">
            <strong>{{ __('Rejected') }}:</strong> {{ $expense->rejection_reason }}
        </p>
    @endif

    <section class="card">
        <dl class="stats">
            <div>
                <dt>{{ __('Amount') }}</dt>
                <dd @class(['danger' => $expense->amount_santim < 0])>{{ $money::format($expense->amount_santim) }}</dd>
            </div>
            @if ($expense->corrections->isNotEmpty())
                <div>
                    <dt>{{ __('After corrections') }}</dt>
                    <dd id="net-amount" @class(['danger' => $netSantim < 0])>{{ $money::format($netSantim) }}</dd>
                </div>
            @endif
            <div>
                <dt>{{ __('Date spent') }}</dt>
                <dd>{{ \App\Support\Dates::format($expense->spent_on) }}</dd>
            </div>
            <div>
                <dt>{{ __('Category') }}</dt>
                <dd>{{ $expense->category?->name ?? '—' }}</dd>
            </div>
        </dl>

        <table>
            <tbody>
                <tr>
                    <th scope="row">{{ __('Project') }}</th>
                    <td><a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a></td>
                </tr>
                @if ($expense->task)
                    <tr>
                        <th scope="row">{{ __('Task') }}</th>
                        <td><a href="{{ \App\Support\Tasks\TaskPage::url($organization, $project, $expense->task) }}">{{ $expense->task->reference() }}</a> {{ $expense->task->title }}</td>
                    </tr>
                @endif
                <tr>
                    <th scope="row">{{ __('Vendor') }}</th>
                    <td>{{ $expense->vendor ?? '—' }}</td>
                </tr>
                <tr>
                    <th scope="row">{{ __('Receipt no.') }}</th>
                    <td>{{ $expense->reference_no ?? '—' }}</td>
                </tr>
                <tr>
                    <th scope="row">{{ __('Description') }}</th>
                    <td class="whitespace-pre-line break-words">{{ $expense->description ?? '—' }}</td>
                </tr>
                <tr>
                    <th scope="row">{{ __('Entered by') }}</th>
                    <td>{{ $expense->creator?->name ?? __('Deleted user') }} <span class="muted">{{ $when($expense->created_at) }}</span></td>
                </tr>
                @if ($expense->submitted_at)
                    <tr>
                        <th scope="row">{{ __('Submitted by') }}</th>
                        <td>{{ $expense->submitter?->name ?? __('Deleted user') }} <span class="muted">{{ $when($expense->submitted_at) }}</span></td>
                    </tr>
                @endif
                @if ($expense->decided_at)
                    <tr>
                        <th scope="row">{{ $status === \App\Enums\ExpenseStatus::Rejected ? __('Rejected by') : __('Approved by') }}</th>
                        <td>{{ $expense->decider?->name ?? __('Deleted user') }} <span class="muted">{{ $when($expense->decided_at) }}</span></td>
                    </tr>
                @endif
                @if ($expense->paid_at)
                    <tr>
                        <th scope="row">{{ __('Paid') }}</th>
                        <td>{{ $when($expense->paid_at) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </section>

    <section class="card" id="receipts">
        <h2>{{ __('Receipts') }}</h2>

        @if ($expense->attachments->isEmpty())
            <p class="empty">{{ __('No receipt attached.') }}</p>
        @else
            <ul class="m-0 flex list-none flex-col gap-3 p-0">
                @foreach ($expense->attachments as $receipt)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-line pb-3 last:border-b-0 last:pb-0">
                        <div class="min-w-0">
                            <a class="break-all" href="{{ route('attachments.show', [$organization, $receipt]) }}" download>{{ $receipt->original_name }}</a>
                            <p class="muted m-0 text-sm">
                                {{ \App\Support\Collaboration\AttachmentStore::readableSize($receipt->size_bytes) }}
                                &middot; {{ $receipt->uploader?->name ?? __('Deleted user') }}
                                &middot; {{ $when($receipt->created_at) }}
                            </p>
                        </div>

                        @if ($mine)
                            <form method="POST" action="{{ route('attachments.destroy', [$organization, $receipt]) }}"
                                  onsubmit="return confirm(@js(__('Delete this receipt?')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @error('receipt')
            <p class="danger mt-3" role="alert">{{ $message }}</p>
        @enderror

        @if ($mine)
            <form method="POST" action="{{ route('expenses.receipts.store', [$organization, $expense]) }}"
                  enctype="multipart/form-data" class="inline-form mt-4">
                @csrf
                <label>
                    <span>{{ __('Add a receipt') }} <span class="muted">{{ __('Images, PDF, Office documents, CSV, text or ZIP, up to 20 MB.') }}</span></span>
                    <input type="file" name="file" id="receipt-file" required
                           accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.zip"
                           @error('file') aria-invalid="true" aria-describedby="receipt-file-error" @enderror>
                    @error('file')
                        <small id="receipt-file-error" class="danger">{{ $message }}</small>
                    @enderror
                </label>
                <button type="submit" class="button button-quiet">{{ __('Upload') }}</button>
            </form>
        @endif
    </section>

    @if ($mine || $canApprove || $canPay || $canCorrect)
        <section class="card" id="actions">
            <h2>{{ __('Next step') }}</h2>

            @error('expense')
                <p class="danger" role="alert">{{ $message }}</p>
            @enderror

            @if ($mine)
                <form method="POST" action="{{ route('expenses.submit', [$organization, $expense]) }}" class="stack">
                    @csrf
                    <p class="muted m-0">{{ __('Once submitted, the expense can no longer be changed unless it is rejected.') }}</p>
                    <div><button type="submit" class="button">{{ __('Submit for approval') }}</button></div>
                </form>
            @endif

            @if ($canApprove)
                <div class="flex flex-wrap items-end gap-4">
                    <form method="POST" action="{{ route('expenses.approve', [$organization, $expense]) }}">
                        @csrf
                        <button type="submit" class="button">{{ __('Approve') }}</button>
                    </form>

                    <form method="POST" action="{{ route('expenses.reject', [$organization, $expense]) }}" class="inline-form">
                        @csrf
                        <label>
                            {{ __('Reason for rejecting') }}
                            <input type="text" name="rejection_reason" id="rejection_reason" required maxlength="500" value="{{ old('rejection_reason') }}"
                                   @error('rejection_reason') aria-invalid="true" aria-describedby="rejection_reason-error" @enderror>
                            @error('rejection_reason')
                                <small id="rejection_reason-error" class="danger">{{ $message }}</small>
                            @enderror
                        </label>
                        <button type="submit" class="button button-danger">{{ __('Reject') }}</button>
                    </form>
                </div>
            @endif

            @if ($canPay)
                <form method="POST" action="{{ route('expenses.pay', [$organization, $expense]) }}" class="mb-4">
                    @csrf
                    <button type="submit" class="button">{{ __('Mark as paid') }}</button>
                </form>
            @endif

            @if ($canCorrect)
                <h3>{{ __('Add a correction') }}</h3>
                <p class="muted">{{ __('An approved expense is never edited. Enter the difference: a minus sign takes away from it.') }}</p>
                <form method="POST" action="{{ route('expenses.correct', [$organization, $expense]) }}" class="inline-form">
                    @csrf
                    <label>
                        {{ __('Amount (ETB)') }}
                        <input type="text" name="amount" id="correction-amount" inputmode="text" autocomplete="off" required placeholder="-250.00" class="w-32"
                               value="{{ old('amount') }}"
                               @error('amount') aria-invalid="true" aria-describedby="correction-amount-error" @enderror>
                    </label>
                    <label class="grow">
                        {{ __('Reason') }}
                        <input type="text" name="reason" id="correction-reason" required maxlength="2000" value="{{ old('reason') }}"
                               @error('reason') aria-invalid="true" aria-describedby="correction-reason-error" @enderror>
                    </label>
                    <button type="submit" class="button button-quiet">{{ __('Add correction') }}</button>
                </form>
                @error('amount')
                    <p id="correction-amount-error" class="danger mt-2" role="alert">{{ $message }}</p>
                @enderror
                @error('reason')
                    <p id="correction-reason-error" class="danger mt-2" role="alert">{{ $message }}</p>
                @enderror
            @endif
        </section>
    @endif

    @if ($expense->corrections->isNotEmpty())
        <section class="card" id="corrections">
            <h2>{{ __('Corrections') }}</h2>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Reason') }}</th>
                            <th>{{ __('Entered by') }}</th>
                            <th class="num">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expense->corrections->sortBy('id') as $correction)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('expenses.show', [$organization, $correction]) }}">{{ $when($correction->created_at) }}</a></td>
                                <td class="break-words">{{ $correction->description }}</td>
                                <td>{{ $correction->creator?->name ?? __('Deleted user') }}</td>
                                <td @class(['num', 'danger' => $correction->amount_santim < 0])>{{ $money::format($correction->amount_santim) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row" colspan="3">{{ __('Expense after corrections') }}</th>
                            <td @class(['num', 'font-bold', 'danger' => $netSantim < 0])>{{ $money::format($netSantim) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @endif

    <section class="card" id="history">
        <h2>{{ __('History') }}</h2>

        @if ($history->isEmpty())
            <p class="empty">{{ __('Nothing recorded yet.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($history as $event)
                    <li class="border-b border-line py-2 text-sm last:border-b-0">
                        <strong>{{ $event->actor?->name ?? __('System') }}</strong>
                        {{ $actions[$event->action] ?? $event->action }}
                        <time class="muted whitespace-nowrap" datetime="{{ $event->created_at->toIso8601String() }}">{{ $when($event->created_at) }}</time>
                        @if ($event->changes)
                            <span class="muted block break-words">{{ \App\Http\Controllers\Organizations\AuditLogController::describe($event) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
