@extends('layouts.app')

@section('title', __('Revise the budget of :project', ['project' => $project->name]))

@section('content')
    @php
        $money = \App\Support\Money::class;
        $oldAmounts = session()->getOldInput('amounts');
    @endphp

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('budget.show', [$organization, $project]) }}">{{ __('Budget') }}</a> /
        {{ __('Revise') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Revise budget') }}</h1>

    <section class="card card-narrow">
        <p class="muted">{{ __('Enter the budget for each category in Birr. An empty amount means nothing is budgeted there. Saving makes a new revision; earlier revisions are kept.') }}</p>

        {{-- The total shown while typing is only a preview: the server adds up the amounts itself. --}}
        <form method="POST" action="{{ route('budget.revise', [$organization, $project]) }}" class="stack"
              x-data="{
                  total: null,
                  recalculate() {
                      let sum = 0, valid = true;
                      this.$root.querySelectorAll('[data-amount]').forEach((input) => {
                          const value = input.value.trim();
                          if (value === '') return;
                          if (! /^\d{1,12}(\.\d{1,2})?$/.test(value)) { valid = false; return; }
                          const [whole, fraction = ''] = value.split('.');
                          sum += Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
                      });
                      this.total = valid ? sum : null;
                  },
                  format(santim) {
                      return 'ETB ' + Math.floor(santim / 100).toLocaleString('en-US') + '.' + String(santim % 100).padStart(2, '0');
                  },
              }"
              x-init="recalculate()">
            @csrf

            @error('amounts')
                <p class="danger" id="amounts-error">{{ $message }}</p>
            @enderror

            @foreach ($categories as $category)
                @php
                    $field = 'amounts.'.$category->id;
                    // After a refused submission, show what was typed (an emptied field stays empty).
                    $value = is_array($oldAmounts) && array_key_exists($category->id, $oldAmounts)
                        ? (is_scalar($oldAmounts[$category->id]) ? (string) $oldAmounts[$category->id] : '')
                        : (isset($current[$category->id]) ? $money::toInput($current[$category->id]) : '');
                @endphp
                <label>
                    <span>
                        {{ $category->name }}
                        @if ($category->isArchived())
                            <span class="muted">{{ __('(archived)') }}</span>
                        @endif
                    </span>
                    <input type="text" inputmode="decimal" name="amounts[{{ $category->id }}]" id="amount-{{ $category->id }}"
                           value="{{ $value }}" placeholder="0.00" autocomplete="off" data-amount x-on:input="recalculate()"
                           @error($field) aria-invalid="true" aria-describedby="amount-{{ $category->id }}-error" @enderror>
                    @error($field)
                        <small id="amount-{{ $category->id }}-error" class="danger">{{ $message }}</small>
                    @enderror
                </label>
            @endforeach

            <dl class="stats">
                <div>
                    <dt>{{ __('Current total') }}</dt>
                    <dd>{{ $money::format($project->budget_santim) }}</dd>
                </div>
                <div x-cloak x-show="total !== null" aria-live="polite">
                    <dt>{{ __('New total') }}</dt>
                    <dd x-text="total === null ? '' : format(total)"></dd>
                </div>
            </dl>

            <label>
                <span>{{ __('Reason for the change') }}</span>
                <textarea name="reason" id="reason" rows="3" required maxlength="500"
                          @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason') }}</textarea>
                @error('reason')
                    <small id="reason-error" class="danger">{{ $message }}</small>
                @enderror
            </label>

            <div class="actions">
                <button type="submit" class="button">{{ __('Save new revision') }}</button>
                <a href="{{ route('budget.show', [$organization, $project]) }}">{{ __('Cancel') }}</a>
            </div>
        </form>
    </section>
@endsection
