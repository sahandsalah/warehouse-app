@use('App\Enums\TransactionType')
@use('App\Support\Quantity')
{{-- Movement history of one item (spec section 7): date, reference, type, team or source, quantity, approved by. --}}
<x-layouts.app :title="$item->name">
    {{-- Warehouse stock is only meaningful with stock limits on (STOCK_LIMITS); otherwise there may be no imports. --}}
    @if (\App\Support\Counting::stockLimits())
        <div class="card mb-4 flex items-center justify-between">
            <span class="text-slate-600">{{ __('stock.current') }}</span>
            <span class="text-2xl font-bold text-teal-800" dir="ltr">{{ Quantity::format($current) }} {{ $item->unit->value }}</span>
        </div>
    @endif
    <x-counting-note class="mb-3" />

    <h2 class="mb-2 text-lg font-semibold">{{ __('stock.history') }}</h2>
    @if ($movements->isEmpty())
        <div class="card text-slate-600">{{ __('stock.no_movements') }}</div>
    @endif

    <ul class="space-y-2">
        @foreach ($movements as $m)
            @php
                $type = TransactionType::from($m->type);
                $sign = $type === TransactionType::Export ? '−' : '+';
                $who = $type === TransactionType::Import ? $m->imported_from : ($m->is_other ? __('settings.other_team').': '.$m->other_team_name : $m->team_name);
            @endphp
            <li>
                <a href="{{ route('transactions.show', $m->transaction_id) }}" class="card block p-3 hover:border-teal-600">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $type->label() }}</p>
                            <p class="truncate text-slate-700"><bdi>{{ $who }}</bdi></p>
                        </div>
                        <p dir="ltr" @class(['shrink-0 text-lg font-bold',
                                             'text-green-800' => $sign === '+', 'text-red-800' => $sign === '−'])>
                            {{ $sign }}{{ Quantity::format($m->quantity) }} {{ $item->unit->value }}
                        </p>
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        <span dir="ltr">{{ \Illuminate\Support\Carbon::parse($m->transaction_date)->format('Y-m-d') }}</span>
                        · <span dir="ltr">{{ $m->reference }}</span>
                        @if ($m->status === 'pending')
                            · <span class="badge bg-amber-100 text-amber-900">{{ __('transactions.status.pending') }}</span>
                        @else
                            · {{ __('approvals.approved_by') }} {{ $m->approved_by }}
                        @endif
                    </p>
                </a>
            </li>
        @endforeach
    </ul>
    <p class="mt-2 text-xs text-slate-500">{{ __('stock.sign_hint') }}</p>

    <div class="mt-4">{{ $movements->links('pagination::simple-tailwind') }}</div>
</x-layouts.app>
