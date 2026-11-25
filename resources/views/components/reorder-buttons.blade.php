{{-- Up / down arrows (44 px+) used to reorder items and teams. --}}
@props(['up', 'down', 'first' => false, 'last' => false])
<div class="flex shrink-0 gap-1">
    <form method="POST" action="{{ $up }}">
        @csrf
        <button type="submit" class="btn-secondary min-h-11 min-w-11 px-2" @disabled($first) aria-label="{{ __('settings.move_up') }}">
            <x-icon name="up" class="size-5" />
        </button>
    </form>
    <form method="POST" action="{{ $down }}">
        @csrf
        <button type="submit" class="btn-secondary min-h-11 min-w-11 px-2" @disabled($last) aria-label="{{ __('settings.move_down') }}">
            <x-icon name="down" class="size-5" />
        </button>
    </form>
</div>
