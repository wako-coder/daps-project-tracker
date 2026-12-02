{{-- The settings of a goal; $goal is null for a new one. --}}
@php($linkedIds = $goal?->projectIds() ?? [])
<div x-data="{ measure: @js(old('measure', $goal?->measure ?? 'projects')) }" class="stack">
    <label>{{ __('Goal') }} <input type="text" name="title" value="{{ old('title', $goal?->title) }}" maxlength="200" required placeholder="{{ __('Hand over three buildings this year') }}"></label>
    <label>
        <span>{{ __('Description') }} <span class="muted">{{ __('(optional)') }}</span></span>
        <textarea name="description" rows="2" maxlength="2000">{{ old('description', $goal?->description) }}</textarea>
    </label>
    <div class="inline-form">
        <label>
            {{ __('Owner') }}
            <select name="owner_id">
                <option value="">—</option>
                @foreach ($members as $member)
                    <option value="{{ $member->id }}" @selected((string) old('owner_id', $goal?->owner_id) === (string) $member->id)>{{ $member->name }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('From') }} <input type="date" name="period_start" value="{{ old('period_start', $goal?->period_start?->toDateString() ?? now()->startOfYear()->toDateString()) }}" required></label>
        <label>{{ __('To') }} <input type="date" name="period_end" value="{{ old('period_end', $goal?->period_end?->toDateString() ?? now()->endOfYear()->toDateString()) }}" required></label>
    </div>
    <label>
        {{ __('Measured by') }}
        <select name="measure" x-model="measure">
            <option value="projects">{{ __('Progress of its projects (tasks done)') }}</option>
            <option value="number">{{ __('A number we report (e.g. buildings handed over)') }}</option>
        </select>
    </label>
    <div class="inline-form" x-show="measure === 'number'" @if (old('measure', $goal?->measure ?? 'projects') !== 'number') style="display: none" @endif>
        <label>{{ __('Target') }} <input type="number" name="target" min="1" value="{{ old('target', $goal?->measure === 'number' ? $goal->target : '') }}" class="w-32"></label>
        <label><span>{{ __('Unit') }} <span class="muted">{{ __('(optional)') }}</span></span> <input type="text" name="unit" maxlength="30" value="{{ old('unit', $goal?->unit) }}" placeholder="{{ __('buildings') }}"></label>
    </div>
    @if ($projects->isNotEmpty())
        <fieldset class="m-0 border-0 p-0">
            <legend class="mb-1 p-0 text-sm font-semibold">{{ __('Projects that serve this goal') }}</legend>
            @foreach ($projects as $project)
                <label class="mr-3 inline-flex flex-row items-center gap-2 font-normal">
                    <input type="checkbox" name="project_ids[]" value="{{ $project->id }}" @checked(in_array($project->id, old('project_ids', $linkedIds)))> {{ $project->name }}
                </label>
            @endforeach
        </fieldset>
    @endif
</div>
