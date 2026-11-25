@props(['href', 'icon'])
<a href="{{ $href }}" class="flex min-h-14 items-center gap-3 px-4 py-3 hover:bg-slate-50">
    <x-icon :name="$icon" class="size-6 text-teal-800" />
    <span class="flex-1 font-semibold">{{ $slot }}</span>
    <x-icon name="chevron" class="size-5 text-slate-400 rtl:rotate-180" />
</a>
