{{-- The expense ledger's parameters. $values holds the current ones. --}}
<label>
    {{ __('From') }}
    <input type="date" name="from" value="{{ $values['from'] ?? '' }}" required>
</label>
<label>
    {{ __('To') }}
    <input type="date" name="to" value="{{ $values['to'] ?? '' }}" required>
</label>
<label>
    {{ __('Project') }}
    <select name="project_id">
        <option value="">{{ __('All projects') }}</option>
        @foreach ($projects as $project)
            <option value="{{ $project->id }}" @selected((int) ($values['project_id'] ?? 0) === $project->id)>{{ $project->name }} ({{ $project->code }})</option>
        @endforeach
    </select>
</label>
<label>
    {{ __('Category') }}
    <select name="category_id">
        <option value="">{{ __('All categories') }}</option>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected((int) ($values['category_id'] ?? 0) === $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
</label>
<label>
    {{ __('Status') }}
    <select name="status">
        <option value="">{{ __('Any status') }}</option>
        @foreach ($statuses as $status)
            <option value="{{ $status->value }}" @selected(($values['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
        @endforeach
    </select>
</label>
