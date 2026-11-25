@use('App\Enums\Permission', 'P')
@use('App\Enums\TransactionStatus')
<x-layouts.app>
    <div class="mb-4">
        <h1 class="text-2xl font-bold">{{ __('home.hello', ['name' => auth()->user()->name]) }}</h1>
        <p class="text-slate-600">{{ auth()->user()->roleEnum()?->label() }}</p>
    </div>

    @can(P::TransactionsApprove)
        {{-- Filled in Phase 3 with the real pending count. --}}
        <a href="{{ route('approvals.index') }}" class="card mb-4 flex min-h-16 items-center justify-between border-amber-300 bg-amber-50">
            <span class="text-lg font-semibold text-amber-900">
                {{ __('home.waiting_approval', ['count' => $counts['pending'] ?? 0]) }}
            </span>
            <x-icon name="chevron" class="size-6 text-amber-900 rtl:rotate-180" />
        </a>
    @endcan

    @can(P::TransactionsCreate)
        <a href="{{ route('transactions.create') }}" class="btn-primary mb-4 min-h-16 w-full text-lg">
            <x-icon name="plus" class="size-7" />{{ __('home.new_transaction') }}
        </a>
    @endcan

    <h2 class="mb-2 text-lg font-semibold">{{ __('home.by_status') }}</h2>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ($counts as $status => $total)
            @php $s = TransactionStatus::from($status); @endphp
            <div class="card">
                <span class="badge {{ $s->badgeClasses() }}">{{ $s->label() }}</span>
                <p class="mt-2 text-3xl font-bold">{{ $total }}</p>
            </div>
        @endforeach
    </div>

    <h2 class="mb-2 mt-6 text-lg font-semibold">{{ __('home.today') }}</h2>
    @if ($today->isEmpty())
        <div class="card text-slate-600">{{ __('home.nothing_today') }}</div>
    @else
        <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            @foreach ($today as $tx)
                <li>
                    <a href="{{ route('transactions.show', $tx) }}" class="card flex items-center justify-between gap-2 p-3 hover:border-teal-600">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $tx->type->label() }}</p>
                            <p class="truncate text-sm text-slate-600">
                                <bdi>{{ $tx->type === \App\Enums\TransactionType::Import ? $tx->imported_from : ($tx->team?->is_other ? $tx->other_team_name : $tx->team?->name) }}</bdi>
                                · <span dir="ltr">{{ $tx->reference }}</span>
                            </p>
                        </div>
                        <x-status-badge :status="$tx->status" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
