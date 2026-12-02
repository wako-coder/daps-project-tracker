{{--
    Saved filters for a project's task list. Expects: $organization, $project, $role.
    Renders nothing when there is no filter to list and no active filter to save.
--}}
@php
    $savedFilters = \App\Support\Tasks\TaskFilterQuery::savedFor($organization, $project, auth()->user());
    $activeFilter = $role->canWrite() ? \App\Support\Tasks\TaskFilterQuery::clean(request()->query()) : [];
    $savedFilterErrors = isset($errors) ? $errors->getBag('savedFilter') : new \Illuminate\Support\MessageBag;
@endphp
@if ($savedFilters->isNotEmpty() || $activeFilter !== [])
<div class="mb-4 stack">
    @if ($savedFilters->isNotEmpty())
        <nav aria-label="{{ __('Saved filters') }}">
            <ul class="actions list-none p-0 m-0">
                <li class="muted">{{ __('Saved filters:') }}</li>
                @foreach ($savedFilters as $savedFilter)
                    <li class="flex items-center gap-2">
                        <a href="{{ route('projects.show', [$organization, $project] + \App\Support\Tasks\TaskFilterQuery::clean($savedFilter->query ?? [])) }}">{{ $savedFilter->name }}</a>
                        @if ($savedFilter->is_shared)
                            <span class="badge">{{ __('Shared') }}</span>
                        @endif
                        @if ($role->canWrite() && ($savedFilter->user_id === auth()->id() || $role->canManage()))
                            <form method="POST" action="{{ route('saved-filters.destroy', [$organization, $savedFilter]) }}"
                                  onsubmit="return confirm(@js(__('Delete this saved filter?')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link-button danger" aria-label="{{ __('Delete the saved filter :name', ['name' => $savedFilter->name]) }}">{{ __('Delete') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    @if ($activeFilter !== [])
        <form method="POST" action="{{ route('saved-filters.store', [$organization, $project]) }}" class="inline-form">
            @csrf
            @foreach ($activeFilter as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <label>
                {{ __('Save current filter as') }}
                <input type="text" name="name" id="saved-filter-name" maxlength="80" required value="{{ $savedFilterErrors->any() ? old('name') : '' }}"
                       @if ($savedFilterErrors->any()) aria-invalid="true" aria-describedby="saved-filter-error" @endif>
            </label>
            @if ($role->canManage())
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="is_shared" value="1" @checked($savedFilterErrors->any() && old('is_shared'))>
                    {{ __('Share with everyone') }}
                </label>
            @endif
            <button type="submit" class="button button-quiet">{{ __('Save filter') }}</button>
            @if ($savedFilterErrors->any())
                <small id="saved-filter-error" class="danger basis-full">{{ $savedFilterErrors->first() }}</small>
            @endif
        </form>
    @endif
</div>
@endif
