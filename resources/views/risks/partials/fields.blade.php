{{-- Shared by the add form and the edit page. $risk is null when adding. --}}
@php($scale = [1 => __('1 · Very low'), 2 => __('2 · Low'), 3 => __('3 · Medium'), 4 => __('4 · High'), 5 => __('5 · Very high')])

<div class="grid gap-3 sm:grid-cols-2" x-data="{ kind: @js(old('kind', $risk?->kind ?? 'risk')) }">
    <label>
        {{ __('Type') }}
        <select name="kind" x-model="kind">
            <option value="risk">{{ __('Risk: something that might happen') }}</option>
            <option value="issue">{{ __('Issue: something already happening') }}</option>
        </select>
    </label>
    <label>
        {{ __('Title') }}
        <input type="text" name="title" value="{{ old('title', $risk?->title) }}" required maxlength="255">
    </label>
    <label x-show="kind === 'risk'">
        {{ __('Likelihood') }}
        <select name="likelihood" x-bind:disabled="kind !== 'risk'">
            @foreach ($scale as $value => $label)
                <option value="{{ $value }}" @selected((int) old('likelihood', $risk?->likelihood ?? 3) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>
        {{ __('Impact') }}
        <select name="impact">
            @foreach ($scale as $value => $label)
                <option value="{{ $value }}" @selected((int) old('impact', $risk?->impact ?? 3) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>
        {{ __('Owner') }}
        <select name="owner_id">
            <option value="">{{ __('Nobody yet') }}</option>
            @foreach ($members as $member)
                <option value="{{ $member->id }}" @selected((int) old('owner_id', $risk?->owner_id) === $member->id)>{{ $member->name }}</option>
            @endforeach
        </select>
    </label>
    <label>
        {{ __('Review by') }}
        <input type="date" name="review_date" value="{{ old('review_date', $risk?->review_date?->toDateString()) }}">
    </label>
    <label class="sm:col-span-2">
        {{ __('Description') }}
        <textarea name="description" rows="2" maxlength="5000">{{ old('description', $risk?->description) }}</textarea>
    </label>
    <label class="sm:col-span-2">
        {{ __('What we are doing about it') }}
        <textarea name="response" rows="2" maxlength="5000">{{ old('response', $risk?->response) }}</textarea>
    </label>
</div>
