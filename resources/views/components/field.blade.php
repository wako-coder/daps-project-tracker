{{-- A labelled input with its validation message. Extra attributes go to the <input>. --}}
@props(['label', 'name', 'type' => 'text', 'value' => null, 'hint' => null])

<label {{ $attributes->only('class') }}>
    <span>{{ $label }} @if ($hint)<span class="muted">{{ $hint }}</span>@endif</span>
    <input type="{{ $type }}" name="{{ $name }}" id="{{ $name }}"
           @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
           {{ $attributes->except('class') }}>
    @error($name)
        <small id="{{ $name }}-error" class="danger">{{ $message }}</small>
    @enderror
</label>
