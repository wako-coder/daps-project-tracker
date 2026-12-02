{{-- Problems or notes per line of the file; line 0 is the file as a whole. --}}
@if ($problems)
    <h3>{{ $title }}</h3>
    <ul class="text-sm">
        @foreach (array_slice($problems, 0, 50, true) as $line => $messages)
            @foreach ($messages as $message)
                <li>@if ($line > 0)<strong>{{ __('Line :line', ['line' => $line]) }}:</strong> @endif{{ $message }}</li>
            @endforeach
        @endforeach
    </ul>
    @if (count($problems) > 50)
        <p class="muted text-sm">{{ __('And :count more lines.', ['count' => count($problems) - 50]) }}</p>
    @endif
@endif
