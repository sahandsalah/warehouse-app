@use('App\Enums\Permission', 'P')
<x-layouts.app :title="__('nav.more')">
    <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        @can(P::SettingsManage)
            <x-menu-link :href="route('settings.index')" icon="settings">{{ __('screens.settings') }}</x-menu-link>
        @endcan
        @can(P::ReportsView)
            <x-menu-link :href="route('reports.index')" icon="chart">{{ __('screens.reports') }}</x-menu-link>
        @endcan
        @can(P::AuditView)
            <x-menu-link :href="route('audit.index')" icon="shield">{{ __('screens.audit_log') }}</x-menu-link>
        @endcan
        <x-menu-link :href="route('profile')" icon="user">{{ __('screens.profile') }}</x-menu-link>
    </div>

    <form method="POST" action="{{ route('logout') }}" class="mt-4">
        @csrf
        <button type="submit" class="btn-secondary w-full">
            <x-icon name="logout" class="size-6 rtl:rotate-180" />{{ __('auth.logout') }}
        </button>
    </form>
</x-layouts.app>
