@use('App\Enums\Permission', 'P')
@use('App\Enums\TransactionType')
{{-- "My transactions" (Controller) / transactions list (Manager, Auditor) as cards — no tiny tables on phones. --}}
@php $keep = array_filter(array_diff_key($filters, ['status' => 1])); @endphp
<x-layouts.app :title="auth()->user()->can(P::TransactionsViewAll) ? __('transactions.all_title') : __('transactions.my_title')">
    {{-- Search and filters (Manager, Auditor): folded away on phones until opened. --}}
    @if ($viewAll)
        <details class="card mb-4" @if ($activeFilterCount) open @endif>
            <summary class="flex min-h-11 cursor-pointer items-center justify-between font-semibold">
                <span>{{ __('transactions.filters') }}@if ($activeFilterCount) ({{ $activeFilterCount }})@endif</span>
            </summary>
            <form method="GET" action="{{ route('transactions.index') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
                <div class="sm:col-span-2">
                    <label for="q" class="label">{{ __('transactions.search_reference') }}</label>
                    <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="input" dir="ltr" placeholder="WH-2026-000123">
                </div>
                <div>
                    <label for="from" class="label">{{ __('transactions.date_from') }}</label>
                    <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="input" dir="ltr">
                </div>
                <div>
                    <label for="to" class="label">{{ __('transactions.date_to') }}</label>
                    <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="input" dir="ltr">
                </div>
                <div>
                    <label for="type" class="label">{{ __('transactions.fields.type') }}</label>
                    <select id="type" name="type" class="input">
                        <option value="">{{ __('transactions.any') }}</option>
                        @foreach (TransactionType::cases() as $t)
                            <option value="{{ $t->value }}" @selected(($filters['type'] ?? '') === $t->value)>{{ $t->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="team" class="label">{{ __('transactions.fields.team') }}</label>
                    <select id="team" name="team" class="input">
                        <option value="">{{ __('transactions.any') }}</option>
                        @foreach ($teams as $t)
                            <option value="{{ $t->id }}" @selected((string) ($filters['team'] ?? '') === (string) $t->id)>{{ $t->is_other ? __('settings.other_team') : $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="item" class="label">{{ __('transactions.item') }}</label>
                    <select id="item" name="item" class="input">
                        <option value="">{{ __('transactions.any') }}</option>
                        @foreach ($items as $i)
                            <option value="{{ $i->id }}" @selected((string) ($filters['item'] ?? '') === (string) $i->id)>{{ $i->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="user" class="label">{{ __('transactions.created_by') }}</label>
                    <select id="user" name="user" class="input">
                        <option value="">{{ __('transactions.any') }}</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected((string) ($filters['user'] ?? '') === (string) $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:col-span-2">
                    <button type="submit" class="btn-primary">{{ __('transactions.apply_filters') }}</button>
                    <a href="{{ route('transactions.index') }}" class="btn-secondary">{{ __('transactions.clear_filters') }}</a>
                </div>
            </form>
        </details>
    @endif

    {{-- Status filter as large chips (keeps the other filters) --}}
    <nav class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1" aria-label="{{ __('transactions.filter_status') }}">
        <a href="{{ route('transactions.index', $keep) }}"
           @class(['flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold',
                   'border-teal-700 bg-teal-700 text-white' => ! $status, 'border-slate-300 bg-white' => $status])>
            {{ __('transactions.all_statuses') }}
        </a>
        @foreach ($statuses as $s)
            <a href="{{ route('transactions.index', $keep + ['status' => $s->value]) }}"
               @class(['flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold',
                       'border-teal-700 bg-teal-700 text-white' => $status === $s->value, 'border-slate-300 bg-white' => $status !== $s->value])>
                {{ $s->label() }}
            </a>
        @endforeach
    </nav>

    @if ($transactions->isEmpty())
        <div class="card text-slate-600">{{ __('transactions.none') }}</div>
    @endif

    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach ($transactions as $tx)
            <li>
                <a href="{{ route('transactions.show', $tx) }}" class="card block hover:border-teal-600">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold" dir="ltr">{{ $tx->reference ?? __('transactions.draft_no_ref') }}</p>
                        <x-status-badge :status="$tx->status" />
                    </div>
                    <p class="mt-1 font-semibold">{{ $tx->type->label() }}</p>
                    <p class="text-slate-700">
                        <bdi>{{ $tx->type === TransactionType::Import ? $tx->imported_from : ($tx->team?->is_other ? $tx->other_team_name : $tx->team?->name) }}</bdi>
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        <span dir="ltr">{{ $tx->transaction_date->format('Y-m-d') }}</span>
                        · {{ __('transactions.line_count', ['count' => $tx->lines->count()]) }}
                    </p>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="mt-4">{{ $transactions->links('pagination::simple-tailwind') }}</div>
</x-layouts.app>
