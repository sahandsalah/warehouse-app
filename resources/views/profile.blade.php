<x-layouts.app :title="__('screens.profile')">
    @php $user = auth()->user(); @endphp
    <div class="card mb-4 space-y-1">
        <p class="text-lg font-semibold">{{ $user->name }}</p>
        <p class="text-slate-600"><span dir="ltr">{{ $user->username }}</span> · {{ $user->roleEnum()?->label() }}</p>
    </div>

    <div class="card mb-4">
        <h2 class="mb-3 font-semibold">{{ __('profile.language') }}</h2>
        <x-language-switch class="text-slate-700" />
    </div>

    <a href="{{ route('password.edit') }}" class="btn-secondary w-full">
        <x-icon name="key" class="size-6" />{{ __('auth.change_password') }}
    </a>
</x-layouts.app>
