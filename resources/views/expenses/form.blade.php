{{-- Entering a new expense, or editing a draft. Kept short so it fits one phone screen. --}}
@extends('layouts.app')

@php($editing = $expense->exists)

@section('title', $editing ? __('Edit expense') : __('Add expense'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('expenses.project', [$organization, $project]) }}">{{ __('Expenses') }}</a> /
        {{ $editing ? __('Edit expense') : __('Add expense') }}
    </p>

    @if ($project ?? null)
        @include('projects.partials.header')
    @endif

    <section class="card card-narrow">
        <h1>{{ $editing ? __('Edit expense') : __('Add expense') }}</h1>

        <form method="POST" enctype="multipart/form-data" class="stack"
              action="{{ $editing ? route('expenses.update', [$organization, $expense]) : route('expenses.store', [$organization, $project]) }}">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="grid grid-cols-2 gap-3">
                <label>
                    {{ __('Amount (ETB)') }}
                    <input type="text" name="amount" id="amount" inputmode="decimal" autocomplete="off" required placeholder="0.00" class="min-h-11 text-lg"
                           value="{{ old('amount', $expense->amount_santim ? \App\Support\Money::toInput($expense->amount_santim) : '') }}"
                           @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
                    @error('amount')
                        <small id="amount-error" class="danger">{{ $message }}</small>
                    @enderror
                </label>

                <label>
                    {{ __('Date spent') }}
                    <input type="date" name="spent_on" id="spent_on" required class="min-h-11"
                           max="{{ now(auth()->user()->timezone)->toDateString() }}"
                           value="{{ old('spent_on', $expense->spent_on?->toDateString()) }}"
                           @error('spent_on') aria-invalid="true" aria-describedby="spent_on-error" @enderror>
                    @error('spent_on')
                        <small id="spent_on-error" class="danger">{{ $message }}</small>
                    @enderror
                </label>
            </div>

            <label>
                {{ __('Category') }}
                <select name="budget_category_id" id="budget_category_id" required class="min-h-11"
                        @error('budget_category_id') aria-invalid="true" aria-describedby="budget_category_id-error" @enderror>
                    <option value="">{{ __('Choose a category') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((int) old('budget_category_id', $expense->budget_category_id) === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('budget_category_id')
                    <small id="budget_category_id-error" class="danger">{{ $message }}</small>
                @enderror
            </label>

            <label>
                <span>{{ __('Task') }} <span class="muted">{{ __('(optional)') }}</span></span>
                <select name="task_id" id="task_id" class="min-h-11"
                        @error('task_id') aria-invalid="true" aria-describedby="task_id-error" @enderror>
                    <option value="">{{ __('No task') }}</option>
                    @foreach ($tasks as $task)
                        <option value="{{ $task->id }}" @selected((int) old('task_id', $expense->task_id) === $task->id)>{{ $task->reference() }} {{ $task->title }}</option>
                    @endforeach
                </select>
                @error('task_id')
                    <small id="task_id-error" class="danger">{{ $message }}</small>
                @enderror
            </label>

            <div class="grid grid-cols-2 gap-3">
                <x-field :label="__('Vendor')" name="vendor" :value="$expense->vendor" :hint="__('(optional)')" maxlength="255" class="min-w-0" />
                <x-field :label="__('Receipt no.')" name="reference_no" :value="$expense->reference_no" :hint="__('(optional)')" maxlength="100" class="min-w-0" />
            </div>

            <label>
                <span>{{ __('Description') }} <span class="muted">{{ __('(optional)') }}</span></span>
                <textarea name="description" id="description" rows="2" maxlength="2000"
                          @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ old('description', $expense->description) }}</textarea>
                @error('description')
                    <small id="description-error" class="danger">{{ $message }}</small>
                @enderror
            </label>

            <label>
                <span>{{ $editing ? __('Add a receipt') : __('Receipt') }} <span class="muted">{{ __('Photo or PDF, up to 20 MB. Needed above :amount.', ['amount' => \App\Support\Money::format($organization->receipt_required_above_santim)]) }}</span></span>
                <input type="file" name="receipt" id="receipt"
                       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.zip"
                       @error('receipt') aria-invalid="true" aria-describedby="receipt-error" @enderror>
                @error('receipt')
                    <small id="receipt-error" class="danger">{{ $message }}</small>
                @enderror
            </label>

            <div class="actions">
                <button type="submit" name="action" value="draft" class="button button-quiet min-h-11">{{ __('Save draft') }}</button>
                <button type="submit" name="action" value="submit" class="button min-h-11">{{ __('Save and submit') }}</button>
                <a href="{{ $editing ? route('expenses.show', [$organization, $expense]) : route('expenses.project', [$organization, $project]) }}">{{ __('Cancel') }}</a>
            </div>
        </form>
    </section>
@endsection
