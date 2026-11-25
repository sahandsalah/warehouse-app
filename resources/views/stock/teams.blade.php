@use('App\Support\Quantity')
{{-- Team holdings (spec section 7): pick a team, see what it holds now. "Other" is grouped by typed name. --}}
<x-layouts.app :title="__('stock.team_holdings')">
    @include('stock._tabs')

    <form method="GET" action="{{ route('stock.teams') }}" class="mb-4">
        <label for="holder" class="label">{{ __('transactions.fields.team') }}</label>
        <select id="holder" name="holder" class="input" onchange="this.form.submit()">
            <option value="">{{ __('transactions.choose_team') }}</option>
            @foreach ($holders as $h)
                <option value="{{ $h->key }}" @selected($selected === $h->key)>{{ $h->label }}@if ($h->inactive) ({{ __('settings.inactive') }})@endif</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn-primary mt-2 w-full">{{ __('transactions.apply_filters') }}</button></noscript>
    </form>

    @if ($selected !== null)
        @if ($lines->isEmpty())
            <div class="card text-slate-600">{{ __('stock.holds_nothing') }}</div>
        @else
            <div class="card">
                <p class="mb-2 font-semibold"><bdi>{{ $holders[$selected]->label }}</bdi></p>
                <ul class="divide-y divide-slate-200">
                    @foreach ($lines as $l)
                        <li>
                            <a href="{{ route('stock.item', $l->item) }}" class="flex min-h-11 items-center justify-between gap-3 py-2 hover:text-teal-800">
                                <bdi>{{ $l->item->name }}</bdi>
                                <span class="font-semibold" dir="ltr" data-testid="holds-{{ $l->item->id }}">{{ Quantity::format($l->qty) }} {{ $l->item->unit->value }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif
</x-layouts.app>
