@props(['title' => null])
<x-layouts.html :title="$title" class="bg-slate-100">
    <div class="mx-auto flex min-h-dvh w-full max-w-md flex-col px-4 py-6">
        <div class="mb-6 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2 text-teal-800">
                <x-icon name="box" class="size-8" />
                <span class="text-xl font-bold">{{ __('app.name') }}</span>
            </div>
            <x-language-switch class="text-slate-700" />
        </div>
        {{ $slot }}
    </div>
</x-layouts.html>
