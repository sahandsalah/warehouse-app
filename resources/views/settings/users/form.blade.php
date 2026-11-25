@use('App\Enums\Role')
@php $editing = $user->exists; @endphp
<x-layouts.app :title="$editing ? __('settings.edit_user') : __('settings.add_user')">
    <div class="card max-w-xl">
        <form method="POST" action="{{ $editing ? route('settings.users.update', $user) : route('settings.users.store') }}" class="space-y-4">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div>
                <label for="name" class="label">{{ __('settings.full_name') }}</label>
                <input id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="100"
                       @class(['input', 'input-error' => $errors->has('name')])>
            </div>
            <div>
                <label for="username" class="label">{{ __('auth.username') }}</label>
                <input id="username" name="username" value="{{ old('username', $user->username) }}" required maxlength="50"
                       autocapitalize="none" spellcheck="false" dir="ltr"
                       @class(['input', 'input-error' => $errors->has('username')])>
                <p class="mt-1 text-sm text-slate-600">{{ __('settings.username_hint') }}</p>
            </div>
            <div>
                <label for="role" class="label">{{ __('settings.role') }}</label>
                <select id="role" name="role" required @class(['input', 'input-error' => $errors->has('role')])>
                    @foreach (Role::cases() as $role)
                        <option value="{{ $role->value }}" @selected(old('role', $user->roleEnum()?->value ?? Role::Controller->value) === $role->value)>
                            {{ $role->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="language" class="label">{{ __('profile.language') }}</label>
                <select id="language" name="language" class="input">
                    @foreach (config('app.locales') as $code => $label)
                        <option value="{{ $code }}" @selected(old('language', $user->language) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            @if ($editing)
                <label class="flex min-h-11 items-center gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-6 rounded accent-teal-700"
                           @checked(old('is_active', $user->is_active))>
                    <span>{{ __('settings.active') }}</span>
                </label>
            @else
                <div>
                    <label for="password" class="label">{{ __('settings.start_password') }}</label>
                    <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password" dir="ltr"
                           @class(['input', 'input-error' => $errors->has('password')])>
                    <p class="mt-1 text-sm text-slate-600">{{ __('settings.start_password_hint') }}</p>
                </div>
                <div>
                    <label for="password_confirmation" class="label">{{ __('auth.confirm_password') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" dir="ltr" class="input">
                </div>
            @endif

            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="btn-primary flex-1">{{ __('app.save') }}</button>
                <a href="{{ route('settings.users.index') }}" class="btn-secondary flex-1">{{ __('app.cancel') }}</a>
            </div>
        </form>
    </div>

    @if ($editing)
        <div class="card mt-4 max-w-xl">
            <h2 class="mb-1 text-lg font-semibold">{{ __('settings.reset_password') }}</h2>
            <p class="mb-3 text-sm text-slate-600">{{ __('settings.reset_password_hint') }}</p>
            <form method="POST" action="{{ route('settings.users.password', $user) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label for="new_password" class="label">{{ __('auth.new_password') }}</label>
                    <input id="new_password" name="new_password" type="password" required minlength="8" autocomplete="new-password" dir="ltr"
                           @class(['input', 'input-error' => $errors->has('new_password')])>
                </div>
                <div>
                    <label for="new_password_confirmation" class="label">{{ __('auth.confirm_password') }}</label>
                    <input id="new_password_confirmation" name="new_password_confirmation" type="password" required autocomplete="new-password" dir="ltr" class="input">
                </div>
                <button type="submit" class="btn-secondary w-full">{{ __('settings.reset_password') }}</button>
            </form>
        </div>
    @endif
</x-layouts.app>
