{{-- Switches between English and Kurdish. Saved on the account when logged in. --}}
@props(['class' => '', 'compact' => false])
{{-- compact: show only the button for the OTHER language (saves space in the phone header). --}}
<div {{ $attributes->merge(['class' => 'flex gap-1 '.$class]) }}>
    @foreach (config('app.locales') as $code => $label)
        @continue($compact && app()->getLocale() === $code)
        <form method="POST" action="{{ route('locale.switch', $code) }}">
            @csrf
            <button type="submit" lang="{{ $code }}"
                    @class([
                        'min-h-11 min-w-11 rounded-lg px-3 text-sm font-semibold',
                        'bg-teal-700 text-white' => app()->getLocale() === $code,
                        'bg-white/10 text-current hover:bg-white/20 border border-current/20' => app()->getLocale() !== $code,
                    ])
                    @if (app()->getLocale() === $code) aria-current="true" @endif>
                {{ $label }}
            </button>
        </form>
    @endforeach
</div>
