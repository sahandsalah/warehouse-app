{{-- Clear "not allowed" page (spec section 4). Works for guests and logged-in users. --}}
<x-layouts.html :title="__('errors.forbidden_title')" class="bg-slate-100">
    <div class="mx-auto flex min-h-dvh max-w-md flex-col items-center justify-center gap-4 px-4 text-center">
        <x-icon name="lock" class="size-16 text-red-700" />
        <h1 class="text-2xl font-bold">{{ __('errors.forbidden_title') }}</h1>
        <p class="text-slate-700">{{ __('errors.forbidden_text') }}</p>
        <a href="{{ url('/') }}" class="btn-primary w-full">{{ __('errors.go_home') }}</a>
    </div>
</x-layouts.html>
