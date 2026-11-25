<x-layouts.guest :title="__('auth.login_title')">
    <div class="card">
        <h1 class="mb-4 text-2xl font-bold">{{ __('auth.login_title') }}</h1>
        <x-flash />

        <form method="POST" action="{{ route('login.store') }}" class="space-y-4" novalidate>
            @csrf
            <div>
                <label for="username" class="label">{{ __('auth.username') }}</label>
                <input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus
                       autocomplete="username" autocapitalize="none" spellcheck="false" dir="ltr"
                       @class(['input', 'input-error' => $errors->has('username')])>
            </div>
            <div>
                <label for="password" class="label">{{ __('auth.password') }}</label>
                <input id="password" name="password" type="password" required autocomplete="current-password" dir="ltr"
                       @class(['input', 'input-error' => $errors->has('password')])>
            </div>
            <label class="flex min-h-11 items-center gap-3">
                <input type="checkbox" name="remember" value="1" class="size-6 rounded accent-teal-700" @checked(old('remember'))>
                <span>{{ __('auth.remember') }}</span>
            </label>
            <button type="submit" class="btn-primary w-full">{{ __('auth.login') }}</button>
        </form>
    </div>
</x-layouts.guest>
