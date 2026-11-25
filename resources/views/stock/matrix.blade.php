@use('App\Support\Quantity')
{{-- Items × teams matrix (spec section 7). Only teams and items with a holding are shown.
     On phones the table scrolls sideways; the item column stays in place. --}}
<x-layouts.app :title="__('stock.matrix')">
    @include('stock._tabs')

    @if ($items->isEmpty())
        <div class="card text-slate-600">{{ __('stock.no_holdings') }}</div>
    @else
        <p class="mb-2 text-sm text-slate-600">{{ __('stock.matrix_hint') }}</p>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th scope="col" class="sticky start-0 z-10 bg-slate-50 px-3 py-2 text-start font-semibold">{{ __('transactions.item') }}</th>
                        @foreach ($holders as $h)
                            <th scope="col" class="whitespace-nowrap px-3 py-2 text-center font-semibold"><bdi>{{ $h->label }}</bdi></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($items as $item)
                        <tr>
                            <th scope="row" class="sticky start-0 z-10 max-w-40 bg-white px-3 py-2 text-start font-medium">
                                <a href="{{ route('stock.item', $item) }}" class="hover:text-teal-800"><bdi>{{ $item->name }}</bdi></a>
                            </th>
                            @foreach ($holders as $h)
                                @php $q = $cell[$h->key.'|'.$item->id] ?? 0; @endphp
                                <td @class(['px-3 py-2 text-center', 'text-slate-300' => abs($q) < 0.0001, 'font-semibold' => abs($q) >= 0.0001])
                                    dir="ltr" data-testid="cell-{{ $h->key }}-{{ $item->id }}">
                                    {{ abs($q) < 0.0001 ? '·' : Quantity::format($q) }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.app>
