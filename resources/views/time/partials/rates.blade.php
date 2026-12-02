{{-- For managers, under the member list: what an hour of each member's time costs. --}}
<h3 id="rates">{{ __('Hourly rates') }}</h3>
<p class="muted text-sm">{{ __('Used to price the time people log. A new rate applies to time logged from then on.') }}</p>

<div class="table-wrap">
    <table>
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Hourly rate (ETB)') }}</th></tr></thead>
        <tbody>
            @foreach ($members as $member)
                <tr>
                    <td>{{ $member->name }}</td>
                    <td>
                        <form method="POST" action="{{ route('members.rate', [$organization, $member]) }}" class="inline-form">
                            @csrf
                            @method('PUT')
                            <label>
                                <span class="sr-only">{{ __('Hourly rate of :name', ['name' => $member->name]) }}</span>
                                <input type="text" name="hourly_rate" inputmode="decimal" size="10" placeholder="250.00"
                                       value="{{ $member->pivot->hourly_rate_santim !== null ? \App\Support\Money::toInput((int) $member->pivot->hourly_rate_santim) : '' }}">
                            </label>
                            <button type="submit" class="button button-quiet">{{ __('Save') }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
