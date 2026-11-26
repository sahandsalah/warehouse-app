{{--
    Main layout for logged-in users. Mobile first (360 px):
    - top bar: app name, pending-approvals counter (Manager), notification bell, language switch
    - bottom navigation on phones (Home, New, Transactions, Stock, More), only the tabs the role can use
    - the same links in the top bar from tablet width up
--}}
@props(['title' => null])
@use('App\Enums\Permission', 'P')
@php
    $user = auth()->user();
    $tabs = array_values(array_filter([
        ['route' => 'home', 'icon' => 'home', 'label' => __('nav.home'), 'active' => 'home'],
        $user->can(P::TransactionsCreate)
            ? ['route' => 'transactions.create', 'icon' => 'plus', 'label' => __('nav.new'), 'active' => 'transactions.create'] : null,
        ['route' => 'transactions.index', 'icon' => 'list', 'label' => __('nav.transactions'), 'active' => ['transactions.index', 'transactions.show', 'transactions.edit']],
        $user->can(P::StockView)
            ? ['route' => \App\Support\Counting::stockLimits() ? 'stock.index' : 'stock.teams', 'icon' => 'box', 'label' => __('nav.stock'), 'active' => 'stock.*'] : null,
        ['route' => 'more', 'icon' => 'menu', 'label' => __('nav.more'), 'active' => ['more', 'settings.*', 'profile', 'reports.*', 'audit.*', 'password.*', 'notifications.*']],
    ]));
    // Counters shown on every page (spec section 6): pending items for Managers, unread notifications for everyone.
    $pendingCount = $user->can(P::TransactionsApprove)
        ? \App\Models\Transaction::where('status', \App\Enums\TransactionStatus::Pending->value)->where('created_by', '!=', $user->id)->count()
        : null;
    $unreadCount = $user->unreadNotifications()->count();
@endphp
<x-layouts.html :title="$title">
    <header class="sticky top-0 z-20 bg-teal-800 text-white shadow">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-2">
            <a href="{{ route('home') }}" class="flex min-h-11 items-center gap-2 font-bold">
                <x-icon name="box" class="size-7" />
                <span class="hidden text-lg min-[420px]:inline">{{ __('app.name') }}</span>
            </a>
            <nav class="hidden flex-1 justify-center gap-1 md:flex" aria-label="{{ __('nav.main') }}">
                @foreach ($tabs as $tab)
                    <a href="{{ route($tab['route']) }}"
                       @class(['flex min-h-11 items-center gap-2 rounded-lg px-3 font-semibold',
                               'bg-white/20' => request()->routeIs($tab['active']),
                               'hover:bg-white/10' => ! request()->routeIs($tab['active'])])>
                        <x-icon :name="$tab['icon']" class="size-5" />{{ $tab['label'] }}
                    </a>
                @endforeach
            </nav>
            <div class="flex items-center gap-1">
                @if ($pendingCount !== null)
                    <a href="{{ route('approvals.index') }}" title="{{ __('approvals.pending_counter') }}"
                       aria-label="{{ __('approvals.pending_counter') }}: {{ $pendingCount }}"
                       @class(['flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-lg px-2 font-bold',
                               'bg-amber-400 text-amber-950' => $pendingCount > 0, 'bg-white/10' => $pendingCount === 0])>
                        <x-icon name="clipboard" class="size-5" /><span data-testid="pending-count">{{ $pendingCount }}</span>
                    </a>
                @endif
                <a href="{{ route('notifications.index') }}" aria-label="{{ __('notifications.title') }}: {{ $unreadCount }}"
                   class="relative flex min-h-11 min-w-11 items-center justify-center rounded-lg hover:bg-white/10">
                    <x-icon name="bell" class="size-6" />
                    @if ($unreadCount > 0)
                        <span class="absolute end-0.5 top-0.5 min-w-5 rounded-full bg-red-600 px-1 text-center text-xs font-bold" data-testid="unread-count">{{ $unreadCount }}</span>
                    @endif
                </a>
                <x-language-switch compact />
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-5xl px-4 pt-4 pb-28 md:pb-10">
        @if ($title)
            <h1 class="mb-4 text-2xl font-bold text-slate-900">{{ $title }}</h1>
        @endif
        <x-flash />
        {{ $slot }}
    </main>

    {{-- Bottom navigation (phones). Each tab is at least 56 px tall for gloved fingers. --}}
    <nav class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden"
         aria-label="{{ __('nav.main') }}">
        <ul class="flex">
            @foreach ($tabs as $tab)
                @php $active = request()->routeIs($tab['active']); @endphp
                <li class="flex-1">
                    <a href="{{ route($tab['route']) }}" @if ($active) aria-current="page" @endif
                       @class(['flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs font-semibold',
                               'text-teal-800' => $active, 'text-slate-500' => ! $active])>
                        <x-icon :name="$tab['icon']" class="size-6" />
                        <span>{{ $tab['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
</x-layouts.html>
