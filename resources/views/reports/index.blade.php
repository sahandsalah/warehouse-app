{{-- List of the 5 reports (spec section 10). --}}
<x-layouts.app :title="__('screens.reports')">
    <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        @foreach ($keys as $key)
            <a href="{{ route('reports.show', $key) }}" class="flex min-h-16 items-center gap-3 px-4 py-3 hover:bg-slate-50">
                <x-icon name="chart" class="size-6 shrink-0 text-teal-800" />
                <span class="flex-1">
                    <span class="block font-semibold">{{ __('reports.'.$key) }}</span>
                    <span class="block text-sm text-slate-600">{{ __('reports.desc.'.$key) }}</span>
                </span>
                <x-icon name="chevron" class="size-5 text-slate-400 rtl:rotate-180" />
            </a>
        @endforeach
    </div>
</x-layouts.app>
