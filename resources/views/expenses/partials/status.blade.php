{{-- The status of an expense as a badge. Expects $status (App\Enums\ExpenseStatus). --}}
@php
$tone = match ($status) {
    \App\Enums\ExpenseStatus::Approved, \App\Enums\ExpenseStatus::Paid => 'ok',
    \App\Enums\ExpenseStatus::Rejected => 'danger',
    \App\Enums\ExpenseStatus::Submitted => 'strong',
    default => null,
};
@endphp
<x-badge :tone="$tone">{{ $status->label() }}</x-badge>
