{{-- Says which transactions the numbers on this page include (config/warehouse.php COUNT_PENDING). --}}
<p {{ $attributes->merge(['class' => 'text-sm text-slate-600']) }}>
    {{ config('warehouse.count_pending') ? __('stock.counts_pending') : __('stock.approved_only') }}
</p>
