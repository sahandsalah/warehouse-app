<x-layouts.app :title="__('settings.items')">
    <a href="{{ route('settings.items.create') }}" class="btn-primary mb-4 w-full sm:w-auto">
        <x-icon name="plus" class="size-6" />{{ __('settings.add_item') }}
    </a>
    <p class="mb-3 text-sm text-slate-600">{{ __('settings.order_hint') }}</p>

    <ul class="space-y-2">
        @foreach ($items as $item)
            <li @class(['card flex items-center gap-2 p-2 ps-4', 'opacity-60' => ! $item->is_active])>
                <a href="{{ route('settings.items.edit', $item) }}" class="min-w-0 flex-1 py-1">
                    <p class="truncate font-semibold"><bdi>{{ $item->name }}</bdi></p>
                    <div class="mt-1 flex flex-wrap gap-1">
                        <span class="badge bg-slate-100 text-slate-800">{{ $item->unit->label() }}</span>
                        @unless ($item->is_active)
                            <span class="badge bg-slate-200 text-slate-800">{{ __('settings.inactive') }}</span>
                        @endunless
                    </div>
                </a>
                <x-reorder-buttons :up="route('settings.items.move', [$item, 'up'])" :down="route('settings.items.move', [$item, 'down'])"
                                   :first="$loop->first" :last="$loop->last" />
            </li>
        @endforeach
    </ul>
</x-layouts.app>
