@php $editing = $team->exists; @endphp
<x-layouts.app :title="$editing ? __('settings.edit_team') : __('settings.add_team')">
    <div class="card max-w-xl">
        <form method="POST" action="{{ $editing ? route('settings.teams.update', $team) : route('settings.teams.store') }}" class="space-y-4">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div>
                <label for="name" class="label">{{ __('settings.team_name') }}</label>
                <input id="name" name="name" value="{{ old('name', $team->name) }}" required maxlength="100"
                       @class(['input', 'input-error' => $errors->has('name')])>
            </div>

            @if ($editing)
                <label class="flex min-h-11 items-center gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-6 rounded accent-teal-700"
                           @checked(old('is_active', $team->is_active))>
                    <span>{{ __('settings.active') }}</span>
                </label>
                <p class="text-sm text-slate-600">{{ __('settings.inactive_hint') }}</p>
            @endif

            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="btn-primary flex-1">{{ __('app.save') }}</button>
                <a href="{{ route('settings.teams.index') }}" class="btn-secondary flex-1">{{ __('app.cancel') }}</a>
            </div>
        </form>
    </div>

    @if ($editing && ! $team->isUsed())
        <form method="POST" action="{{ route('settings.teams.destroy', $team) }}" class="mt-4 max-w-xl"
              onsubmit="return confirm(@js(__('settings.confirm_delete')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger w-full">{{ __('settings.delete') }}</button>
            <p class="mt-1 text-sm text-slate-600">{{ __('settings.delete_hint') }}</p>
        </form>
    @endif
</x-layouts.app>
