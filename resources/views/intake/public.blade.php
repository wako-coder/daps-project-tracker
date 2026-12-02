@extends('layouts.app')

@section('title', $form->title)

@section('content')
    <section class="card card-narrow">
        <p class="muted text-sm">{{ $organizationName }}</p>
        <h1>{{ $form->title }}</h1>

        @if ($sent)
            <p class="notice">{{ $form->confirmation ?: __('Thank you. Your message has been received.') }}</p>
            <p><a href="{{ route('intake.show', $form->token) }}">{{ __('Send another') }}</a></p>
        @else
            @if ($form->intro)
                <p class="whitespace-pre-line">{{ $form->intro }}</p>
            @endif

            <form method="POST" action="{{ route('intake.submit', $form->token) }}" class="stack">
                @csrf
                {{-- Not for people: hidden from sight and from screen readers. Bots fill it in. --}}
                <div class="hidden" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <label>{{ __('Subject') }} <input type="text" name="title" value="{{ old('title') }}" maxlength="255" required></label>
                <label>
                    <span>{{ __('Details') }} <span class="muted">{{ __('(optional)') }}</span></span>
                    <textarea name="description" rows="5" maxlength="5000">{{ old('description') }}</textarea>
                </label>

                @foreach ($fields as $field)
                    @php($value = old('custom.'.$field->id))
                    @if ($field->type === 'checkbox')
                        <label class="inline-flex flex-row items-center gap-2">
                            <input type="hidden" name="custom[{{ $field->id }}]" value="0">
                            <input type="checkbox" name="custom[{{ $field->id }}]" value="1" @checked($value === '1')> {{ $field->name }}
                        </label>
                    @else
                        <label>
                            <span>{{ $field->name }} @unless ($field->required)<span class="muted">{{ __('(optional)') }}</span>@endunless</span>
                            @if ($field->type === 'select')
                                <select name="custom[{{ $field->id }}]" @required($field->required)>
                                    <option value="">—</option>
                                    @foreach ($field->options ?? [] as $option)
                                        <option value="{{ $option }}" @selected((string) $value === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="{{ $field->type === 'date' ? 'date' : 'text' }}" name="custom[{{ $field->id }}]" value="{{ $value }}" maxlength="500" @required($field->required)>
                            @endif
                        </label>
                    @endif
                @endforeach

                <label>
                    <span>{{ __('Your name') }} @unless ($form->ask_contact)<span class="muted">{{ __('(optional)') }}</span>@endunless</span>
                    <input type="text" name="name" value="{{ old('name') }}" maxlength="150" autocomplete="name" @required($form->ask_contact)>
                </label>
                <label>
                    <span>{{ __('Your email') }} <span class="muted">{{ __('(optional)') }}</span></span>
                    <input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email">
                </label>

                <div><button type="submit" class="button">{{ __('Send') }}</button></div>
            </form>
        @endif
    </section>
@endsection
