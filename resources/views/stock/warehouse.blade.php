@use('App\Support\Quantity')
{{-- Warehouse stock (spec section 7): one card per item with Imported, Exported, Returned and Current. Items at 0 in grey. --}}
<x-layouts.app :title="__('stock.warehouse_title')">
    @include('stock._tabs')

    <div x-data="{ search: '', onlyInStock: false }">
        <div class="mb-3 space-y-2">
            <input type="search" x-model="search" placeholder="{{ __('transactions.search_items') }}" class="input" dir="auto">
            <label class="flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" x-model="onlyInStock" class="size-5 accent-teal-700">
                {{ __('stock.only_in_stock') }}
            </label>
        </div>
        <p class="mb-3 text-sm text-slate-600">{{ __('stock.approved_only') }}</p>

        <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($rows as $r)
                @php $zero = abs($r->current) < 0.0001; @endphp
                <li class="min-w-0" x-show="(search === '' || @js(mb_strtolower($r->item->name)).includes(search.toLowerCase())) && (! onlyInStock || {{ $zero ? 'false' : 'true' }})">
                    <a href="{{ route('stock.item', $r->item) }}"
                       @class(['card block p-3 hover:border-teal-600', 'bg-slate-50 text-slate-400' => $zero])
                       data-testid="stock-row-{{ $r->item->id }}">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p @class(['truncate font-semibold', 'text-slate-500' => $zero])><bdi>{{ $r->item->name }}</bdi></p>
                                @unless ($r->item->is_active)
                                    <span class="badge bg-slate-200 text-slate-700">{{ __('settings.inactive') }}</span>
                                @endunless
                            </div>
                            <p class="shrink-0 text-end" dir="ltr">
                                <span @class(['text-2xl font-bold', 'text-slate-400' => $zero, 'text-teal-800' => ! $zero])
                                      data-testid="current-{{ $r->item->id }}">{{ Quantity::format($r->current) }}</span>
                                <span class="text-sm">{{ $r->item->unit->value }}</span>
                            </p>
                        </div>
                        <dl class="mt-2 grid grid-cols-3 gap-1 text-center text-xs">
                            <div class="rounded bg-slate-100 p-1">
                                <dt class="text-slate-600">{{ __('stock.imported') }}</dt>
                                <dd class="font-semibold" dir="ltr">{{ Quantity::format($r->imported) }}</dd>
                            </div>
                            <div class="rounded bg-slate-100 p-1">
                                <dt class="text-slate-600">{{ __('stock.exported') }}</dt>
                                <dd class="font-semibold" dir="ltr">{{ Quantity::format($r->exported) }}</dd>
                            </div>
                            <div class="rounded bg-slate-100 p-1">
                                <dt class="text-slate-600">{{ __('stock.returned') }}</dt>
                                <dd class="font-semibold" dir="ltr">{{ Quantity::format($r->returned) }}</dd>
                            </div>
                        </dl>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts.app>
