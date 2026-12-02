@extends('layouts.app')

@section('title', __('Task fields of :project', ['project' => $project->name]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Task fields') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Task fields') }}</h1>

    <section class="card">
        <p class="muted text-sm">{{ __('Fields of your own on this project\'s tasks, such as Contractor, Floor or Permit number. A field for every project is shared by all projects of the organization.') }}</p>

        @if ($fields->isEmpty())
            <p class="empty">{{ __('No task fields yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Field') }}</th><th>{{ __('Type') }}</th><th>{{ __('Applies to') }}</th><th class="num">{{ __('Tasks with a value') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($fields as $field)
                            <tr>
                                <td>
                                    <strong>{{ $field->name }}</strong>
                                    @if ($field->required)<span class="badge">{{ __('Required') }}</span>@endif
                                    @if ($field->show_in_list)<span class="badge">{{ __('In the task list') }}</span>@endif
                                    @if ($field->type === 'select')<br><span class="muted text-sm">{{ implode(' · ', $field->options ?? []) }}</span>@endif
                                </td>
                                <td>{{ $types[$field->type] }}</td>
                                <td>{{ $field->project_id ? __('This project') : __('Every project') }}</td>
                                <td class="num">{{ $usage[$field->id] ?? 0 }}</td>
                                <td class="actions">
                                    @if ($role->canManage())
                                        @foreach (['up' => __('Move up'), 'down' => __('Move down')] as $direction => $text)
                                            @if (($direction === 'up' && ! $loop->parent->first) || ($direction === 'down' && ! $loop->parent->last))
                                                <form method="POST" action="{{ route('custom-fields.move', [$organization, $project, $field->id]) }}">
                                                    @csrf
                                                    <input type="hidden" name="direction" value="{{ $direction }}">
                                                    <button type="submit" class="link-button" aria-label="{{ $text }}: {{ $field->name }}">{{ $direction === 'up' ? '↑' : '↓' }}</button>
                                                </form>
                                            @endif
                                        @endforeach
                                        <details>
                                            <summary>{{ __('Edit') }}</summary>
                                            <form method="POST" action="{{ route('custom-fields.update', [$organization, $project, $field->id]) }}" class="stack mt-2">
                                                @csrf
                                                @method('PUT')
                                                <label>{{ __('Name') }} <input type="text" name="name" value="{{ $field->name }}" maxlength="60" required></label>
                                                @if ($field->type === 'select')
                                                    <label>{{ __('Choices, one per line') }} <textarea name="options" rows="4" required>{{ implode("\n", $field->options ?? []) }}</textarea></label>
                                                @endif
                                                @if ($field->type !== 'checkbox')
                                                    <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="required" value="1" @checked($field->required)> {{ __('Required') }}</label>
                                                @endif
                                                <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="show_in_list" value="1" @checked($field->show_in_list)> {{ __('Show in the task list') }}</label>
                                                <div><button type="submit" class="button">{{ __('Save') }}</button></div>
                                            </form>
                                        </details>
                                        <form method="POST" action="{{ route('custom-fields.destroy', [$organization, $project, $field->id]) }}"
                                              onsubmit="return confirm(@js(__('Delete :field and its value on :count tasks?', ['field' => $field->name, 'count' => $usage[$field->id] ?? 0])))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($role->canManage())
            <h3>{{ __('Add a field') }}</h3>
            <form method="POST" action="{{ route('custom-fields.store', [$organization, $project]) }}" class="stack" x-data="{ type: @js(old('type', 'text')) }">
                @csrf
                <label>{{ __('Name') }} <input type="text" name="name" value="{{ old('name') }}" maxlength="60" required></label>
                <label>
                    {{ __('Type') }}
                    <select name="type" x-model="type">
                        @foreach ($types as $value => $text)
                            <option value="{{ $value }}">{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <label x-show="type === 'select'" @if (old('type') !== 'select') style="display: none" @endif>
                    {{ __('Choices, one per line') }}
                    <textarea name="options" rows="4">{{ old('options') }}</textarea>
                </label>
                <label class="inline-flex flex-row items-center gap-2" x-show="type !== 'checkbox'"><input type="checkbox" name="required" value="1" @checked(old('required'))> {{ __('Required') }}</label>
                <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="show_in_list" value="1" @checked(old('show_in_list'))> {{ __('Show in the task list') }}</label>
                <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="every_project" value="1" @checked(old('every_project'))> {{ __('Use on every project of this organization') }}</label>
                <div><button type="submit" class="button">{{ __('Add') }}</button></div>
            </form>
        @else
            <p class="muted text-sm">{{ __('Admins and owners set up task fields.') }}</p>
        @endif
    </section>
@endsection
