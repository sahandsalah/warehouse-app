<x-layouts.app :title="__('settings.teams')">
    <a href="{{ route('settings.teams.create') }}" class="btn-primary mb-4 w-full sm:w-auto">
        <x-icon name="plus" class="size-6" />{{ __('settings.add_team') }}
    </a>
    <p class="mb-3 text-sm text-slate-600">{{ __('settings.order_hint') }}</p>

    @php $movable = $teams->where('is_other', false)->values(); @endphp
    <ul class="space-y-2">
        @foreach ($teams as $team)
            <li @class(['card flex items-center gap-2 p-2 ps-4', 'opacity-60' => ! $team->is_active])>
                @if ($team->is_other)
                    <div class="min-w-0 flex-1 py-1">
                        <p class="font-semibold">{{ __('settings.other_team') }}</p>
                        <p class="text-sm text-slate-600">{{ __('settings.other_team_hint') }}</p>
                    </div>
                @else
                    <a href="{{ route('settings.teams.edit', $team) }}" class="min-w-0 flex-1 py-1">
                        <p class="truncate font-semibold">{{ $team->name }}</p>
                        @unless ($team->is_active)
                            <span class="badge mt-1 bg-slate-200 text-slate-800">{{ __('settings.inactive') }}</span>
                        @endunless
                    </a>
                    <x-reorder-buttons :up="route('settings.teams.move', [$team, 'up'])" :down="route('settings.teams.move', [$team, 'down'])"
                                       :first="$movable->first()->is($team)" :last="$movable->last()->is($team)" />
                @endif
            </li>
        @endforeach
    </ul>
</x-layouts.app>
