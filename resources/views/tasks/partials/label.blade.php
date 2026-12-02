{{-- A label as a small coloured badge. The colour is validated as #rrggbb when the label is saved. --}}
<span class="badge" style="border-color: {{ $label->color }}; box-shadow: inset 4px 0 0 {{ $label->color }}; padding-left: 12px;">{{ $label->name }}</span>
