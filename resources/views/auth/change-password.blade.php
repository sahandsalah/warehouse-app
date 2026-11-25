<x-layouts.app :title="__('auth.change_password')">
    @if ($forced)
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900">
            {{ __('auth.must_change_password') }}
        </div>
    @endif

    <div class="card max-w-md">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label for="current_password" class="label">{{ __('auth.current_password') }}</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password" dir="ltr"
                       @class(['input', 'input-error' => $errors->has('current_password')])>
            </div>
            <div>
                <label for="password" class="label">{{ __('auth.new_password') }}</label>
                <input id="password" name="password" type="password" required autocomplete="new-password" minlength="8" dir="ltr"
                       @class(['input', 'input-error' => $errors->has('password')])>
                <p class="mt-1 text-sm text-slate-600">{{ __('auth.password_hint') }}</p>
            </div>
            <div>
                <label for="password_confirmation" class="label">{{ __('auth.confirm_password') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" dir="ltr" class="input">
            </div>
            <button type="submit" class="btn-primary w-full">{{ __('auth.save_password') }}</button>
        </form>
    </div>

    @if ($forced)
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="btn-secondary w-full max-w-md">{{ __('auth.logout') }}</button>
        </form>
    @endif
</x-layouts.app>
