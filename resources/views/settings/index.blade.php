<x-layouts.app :title="__('screens.settings')">
    <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <x-menu-link :href="route('settings.users.index')" icon="users">{{ __('settings.users') }}</x-menu-link>
        <x-menu-link :href="route('settings.items.index')" icon="tag">{{ __('settings.items') }}</x-menu-link>
        <x-menu-link :href="route('settings.teams.index')" icon="clipboard">{{ __('settings.teams') }}</x-menu-link>
    </div>
</x-layouts.app>
