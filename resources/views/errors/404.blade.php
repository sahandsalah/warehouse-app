{{-- Page not found, in plain words. --}}
<x-layouts.html :title="__('errors.not_found_title')" class="bg-slate-100">
    <div class="mx-auto flex min-h-dvh max-w-md flex-col items-center justify-center gap-4 px-4 text-center">
        <x-icon name="clipboard" class="size-16 text-slate-500" />
        <h1 class="text-2xl font-bold">{{ __('errors.not_found_title') }}</h1>
        <p class="text-slate-700">{{ __('errors.not_found_text') }}</p>
        <a href="{{ url('/') }}" class="btn-primary w-full">{{ __('errors.go_home') }}</a>
    </div>
</x-layouts.html>
