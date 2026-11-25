<x-layouts.app :title="__('settings.users')">
    <a href="{{ route('settings.users.create') }}" class="btn-primary mb-4 w-full sm:w-auto">
        <x-icon name="plus" class="size-6" />{{ __('settings.add_user') }}
    </a>

    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach ($users as $user)
            <li>
                <a href="{{ route('settings.users.edit', $user) }}" @class(['card flex items-center gap-3 hover:border-teal-600', 'opacity-60' => ! $user->is_active])>
                    <x-icon name="user" class="size-8 shrink-0 text-slate-500" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ $user->name }}</p>
                        <p class="truncate text-sm text-slate-600" dir="ltr">{{ $user->username }}</p>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <span class="badge bg-teal-100 text-teal-900">{{ $user->roleEnum()?->label() }}</span>
                            @unless ($user->is_active)
                                <span class="badge bg-slate-200 text-slate-800">{{ __('settings.inactive') }}</span>
                            @endunless
                            @if ($user->must_change_password)
                                <span class="badge bg-amber-100 text-amber-900">{{ __('settings.temp_password') }}</span>
                            @endif
                        </div>
                    </div>
                    <x-icon name="chevron" class="size-5 text-slate-400 rtl:rotate-180" />
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.app>
