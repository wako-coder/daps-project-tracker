{{-- The settings of an intake form; $form is null for a new one. --}}
<label>{{ __('Title') }} <input type="text" name="title" value="{{ $form?->title }}" maxlength="150" required placeholder="{{ __('Report a defect') }}"></label>
<label>
    <span>{{ __('Text above the form') }} <span class="muted">{{ __('(optional)') }}</span></span>
    <textarea name="intro" rows="2" maxlength="1000">{{ $form?->intro }}</textarea>
</label>
<label>
    <span>{{ __('Message after sending') }} <span class="muted">{{ __('(optional)') }}</span></span>
    <input type="text" name="confirmation" value="{{ $form?->confirmation }}" maxlength="500">
</label>
<label class="inline-flex flex-row items-center gap-2">
    <input type="checkbox" name="ask_contact" value="1" @checked($form?->ask_contact ?? true)> {{ __('The sender must give their name') }}
</label>
@if ($fields->isNotEmpty())
    <fieldset class="m-0 border-0 p-0">
        <legend class="mb-1 p-0 text-sm font-semibold">{{ __('Also ask for these task fields') }}</legend>
        @foreach ($fields as $field)
            <label class="mr-3 inline-flex flex-row items-center gap-2 font-normal">
                <input type="checkbox" name="field_ids[]" value="{{ $field->id }}" @checked(in_array($field->id, $form?->field_ids ?? [], true))> {{ $field->name }}
            </label>
        @endforeach
    </fieldset>
@endif
<div class="inline-form">
    <label>
        {{ __('Priority of the new task') }}
        <select name="priority">
            @foreach ($priorities as $option)
                <option value="{{ $option->value }}" @selected(($form?->priority ?? 'medium') === $option->value)>{{ $option->label() }}</option>
            @endforeach
        </select>
    </label>
    <label>
        {{ __('Assign it to') }}
        <select name="default_assignee_id">
            <option value="">{{ __('Unassigned') }}</option>
            @foreach ($members as $member)
                <option value="{{ $member->id }}" @selected($form?->default_assignee_id === $member->id)>{{ $member->name }}</option>
            @endforeach
        </select>
    </label>
    <label>
        {{ __('Label') }}
        <select name="default_label_id">
            <option value="">{{ __('No label') }}</option>
            @foreach ($labels as $label)
                <option value="{{ $label->id }}" @selected($form?->default_label_id === $label->id)>{{ $label->name }}</option>
            @endforeach
        </select>
    </label>
</div>
