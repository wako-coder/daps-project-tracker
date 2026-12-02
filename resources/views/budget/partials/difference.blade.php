{{-- A change in a budget amount. The words and the arrow carry the direction; the colour only repeats it. --}}
@if ($difference > 0)
    <span>▲ {{ __('Increased by :amount', ['amount' => \App\Support\Money::format($difference)]) }}</span>
@elseif ($difference < 0)
    <span>▼ {{ __('Decreased by :amount', ['amount' => \App\Support\Money::format(-$difference)]) }}</span>
@else
    <span class="muted">{{ __('No change') }}</span>
@endif
