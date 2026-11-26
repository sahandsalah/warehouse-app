{{-- Switch between the stock views. Without stock limits (STOCK_LIMITS=false) the warehouse view is hidden. --}}
@php
    $views = ['stock.teams' => __('stock.team_holdings'), 'stock.matrix' => __('stock.matrix')];
    if (\App\Support\Counting::stockLimits()) {
        $views = ['stock.index' => __('stock.warehouse')] + $views;
    }
@endphp
<nav class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1" aria-label="{{ __('stock.views') }}">
    @foreach ($views as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
           @class(['flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold',
                   'border-teal-700 bg-teal-700 text-white' => request()->routeIs($route),
                   'border-slate-300 bg-white' => ! request()->routeIs($route)])>
            {{ $label }}
        </a>
    @endforeach
</nav>
<x-counting-note class="mb-3" />
