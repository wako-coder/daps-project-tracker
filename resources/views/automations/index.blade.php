@extends('layouts.app')

@section('title', __('Automations of :project', ['project' => $project->name]))

@section('content')
    @php($actions = ['assign' => __('assign it to'), 'priority' => __('set its priority to'), 'status' => __('move it to'), 'label' => __('add the label')])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Automations') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Automations') }}</h1>

    <section class="card">
        <p class="muted text-sm">{{ __('Rules that do routine work on this project\'s tasks. A change made by a rule does not set off other rules, and the audit log shows which rule made it.') }}</p>

        @if ($rules->isEmpty())
            <p class="empty">{{ __('No automations yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Rule') }}</th><th class="num">{{ __('Times run') }}</th><th>{{ __('Last run') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($rules as $rule)
                            <tr @class(['muted' => ! $rule->active])>
                                <td>
                                    {{ $rule->describe() }}
                                    @unless ($rule->active)<span class="badge">{{ __('Off') }}</span>@endunless
                                </td>
                                <td class="num">{{ $rule->runs }}</td>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($rule->last_run_at, time: true) }}</td>
                                <td class="actions">
                                    @if ($role->canManage())
                                        <form method="POST" action="{{ route('automations.update', [$organization, $project, $rule]) }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="active" value="{{ $rule->active ? 0 : 1 }}">
                                            <button type="submit" class="link-button">{{ $rule->active ? __('Turn off') : __('Turn on') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('automations.destroy', [$organization, $project, $rule]) }}"
                                              onsubmit="return confirm(@js(__('Delete this automation?')))">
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
            <h3>{{ __('Add an automation') }}</h3>
            <form method="POST" action="{{ route('automations.store', [$organization, $project]) }}" class="stack"
                  x-data="{ action: @js(old('action', 'assign')) }">
                @csrf
                <label>
                    {{ __('When') }}
                    <select name="trigger" required>
                        @foreach ($triggers as $value => $text)
                            <option value="{{ $value }}" @selected(old('trigger') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    {{ __('Then') }}
                    <select name="action" x-model="action" required>
                        @foreach ($actions as $value => $text)
                            <option value="{{ $value }}">{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach ($actions as $action => $text)
                    <label x-show="action === @js($action)" @if ($action !== old('action', 'assign')) style="display: none" @endif>
                        {{ $text }}
                        <select name="value_{{ $action }}">
                            @forelse ($options[$action] as $value => $name)
                                <option value="{{ $value }}" @selected(old('value_'.$action) === (string) $value)>{{ $name }}</option>
                            @empty
                                <option value="">{{ __('None available') }}</option>
                            @endforelse
                        </select>
                    </label>
                @endforeach
                <div><button type="submit" class="button">{{ __('Add') }}</button></div>
            </form>
        @else
            <p class="muted text-sm">{{ __('Admins and owners set up automations.') }}</p>
        @endif
    </section>
@endsection
