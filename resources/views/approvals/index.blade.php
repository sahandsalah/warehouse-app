@use('App\Enums\TransactionType')
{{-- Manager's approval queue: pending transactions, oldest first (spec section 9). --}}
<x-layouts.app :title="__('screens.approvals')">
    @if ($pending->isEmpty())
        <div class="card flex items-center gap-3 text-slate-700">
            <x-icon name="check" class="size-8 text-green-700" />
            {{ __('approvals.queue_empty') }}
        </div>
    @else
        <p class="mb-3 text-slate-600">{{ __('approvals.queue_hint', ['count' => $pending->count()]) }}</p>
    @endif

    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach ($pending as $tx)
            <li>
                <a href="{{ route('transactions.show', $tx) }}" class="card block border-amber-300 hover:border-teal-600">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold" dir="ltr">{{ $tx->reference }}</p>
                        <x-status-badge :status="$tx->status" />
                    </div>
                    <p class="mt-1 font-semibold">{{ $tx->type->label() }}</p>
                    <p class="text-slate-700">
                        <bdi>{{ $tx->type === TransactionType::Import ? $tx->imported_from : ($tx->team?->is_other ? $tx->other_team_name : $tx->team?->name) }}</bdi>
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $tx->creator->name }} · {{ __('transactions.line_count', ['count' => $tx->lines->count()]) }}
                    </p>
                    <p class="text-sm text-amber-800">
                        {{ __('approvals.waiting_since') }} <span dir="ltr">{{ $tx->submitted_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span>
                    </p>
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.app>
