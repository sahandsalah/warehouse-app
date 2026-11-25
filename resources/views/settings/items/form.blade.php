@use('App\Enums\Unit')
@php $editing = $item->exists; @endphp
<x-layouts.app :title="$editing ? __('settings.edit_item') : __('settings.add_item')">
    <div class="card max-w-xl">
        <form method="POST" action="{{ $editing ? route('settings.items.update', $item) : route('settings.items.store') }}" class="space-y-4">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div>
                <label for="name" class="label">{{ __('settings.item_name') }}</label>
                <input id="name" name="name" value="{{ old('name', $item->name) }}" required maxlength="150" dir="ltr"
                       @class(['input', 'input-error' => $errors->has('name')])>
                <p class="mt-1 text-sm text-slate-600">{{ __('settings.item_name_hint') }}</p>
            </div>
            <div>
                <label for="unit" class="label">{{ __('settings.unit') }}</label>
                <select id="unit" name="unit" @class(['input', 'input-error' => $errors->has('unit')])>
                    @foreach (Unit::cases() as $unit)
                        <option value="{{ $unit->value }}" @selected(old('unit', $item->unit?->value) === $unit->value)>
                            {{ $unit->label() }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-sm text-slate-600">{{ __('settings.unit_hint') }}</p>
            </div>

            @if ($editing)
                <label class="flex min-h-11 items-center gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-6 rounded accent-teal-700"
                           @checked(old('is_active', $item->is_active))>
                    <span>{{ __('settings.active') }}</span>
                </label>
                <p class="text-sm text-slate-600">{{ __('settings.inactive_hint') }}</p>
            @endif

            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="btn-primary flex-1">{{ __('app.save') }}</button>
                <a href="{{ route('settings.items.index') }}" class="btn-secondary flex-1">{{ __('app.cancel') }}</a>
            </div>
        </form>
    </div>

    @if ($editing && ! $item->isUsed())
        <form method="POST" action="{{ route('settings.items.destroy', $item) }}" class="mt-4 max-w-xl"
              onsubmit="return confirm(@js(__('settings.confirm_delete')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger w-full">{{ __('settings.delete') }}</button>
            <p class="mt-1 text-sm text-slate-600">{{ __('settings.delete_hint') }}</p>
        </form>
    @endif
</x-layouts.app>
