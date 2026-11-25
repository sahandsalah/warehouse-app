@use('App\Enums\Permission', 'P')
@use('App\Enums\TransactionStatus')
@use('App\Enums\TransactionType')
@use('App\Support\Quantity')
{{-- Transaction detail: data, zoomable receipt, items, Approve/Reject (Manager), status timeline (spec sections 6 and 9). --}}
@php
    $tz = config('app.display_timezone');
    $canReview = auth()->user()->can(P::TransactionsApprove)
        && $transaction->status === TransactionStatus::Pending
        && $transaction->created_by !== auth()->id();
@endphp
<x-layouts.app :title="$transaction->reference ?? __('transactions.draft_no_ref')">

    @if ($transaction->status === TransactionStatus::Rejected && $transaction->rejection_reason)
        <div class="mb-4 rounded-xl border border-red-300 bg-red-50 p-4 text-red-900" role="alert">
            <p class="font-bold">{{ __('approvals.rejected_because') }}</p>
            <p class="mt-1 whitespace-pre-line"><bdi>{{ $transaction->rejection_reason }}</bdi></p>
            @can('update', $transaction)
                <p class="mt-2 text-sm">{{ __('approvals.fix_and_resend') }}</p>
            @endcan
        </div>
    @endif

    <div class="card mb-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <p class="text-lg font-bold">{{ $transaction->type->label() }}</p>
            <x-status-badge :status="$transaction->status" />
        </div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
            @if ($transaction->type === TransactionType::Import)
                <dt class="text-slate-600">{{ __('transactions.fields.imported_from') }}</dt>
                <dd class="font-semibold"><bdi>{{ $transaction->imported_from }}</bdi></dd>
            @else
                <dt class="text-slate-600">{{ __('transactions.fields.team') }}</dt>
                <dd class="font-semibold">
                    <bdi>{{ $transaction->team?->is_other ? __('settings.other_team').': '.$transaction->other_team_name : $transaction->team?->name }}</bdi>
                </dd>
            @endif
            <dt class="text-slate-600">{{ __('transactions.fields.date') }}</dt>
            <dd class="font-semibold" dir="ltr">{{ $transaction->transaction_date->format('Y-m-d') }}</dd>
            <dt class="text-slate-600">{{ __('transactions.created_by') }}</dt>
            <dd>{{ $transaction->creator->name }}</dd>
            @if ($transaction->submitted_at)
                <dt class="text-slate-600">{{ __('transactions.submitted_at') }}</dt>
                <dd dir="ltr">{{ $transaction->submitted_at->timezone($tz)->format('Y-m-d H:i') }}</dd>
            @endif
            @if ($transaction->reviewer && $transaction->reviewed_at)
                <dt class="text-slate-600">{{ $transaction->status === TransactionStatus::Approved ? __('approvals.approved_by') : __('approvals.reviewed_by') }}</dt>
                <dd>{{ $transaction->reviewer->name }} · <span dir="ltr">{{ $transaction->reviewed_at->timezone($tz)->format('Y-m-d H:i') }}</span></dd>
            @endif
        </dl>
    </div>

    {{-- Receipt photo with a full-screen viewer: tap to open, zoom buttons, drag/scroll to move, pinch on phones. --}}
    @if ($transaction->receipt_image_path)
        <div class="card mb-4" x-data="{ open: false, zoom: 1 }" x-on:keydown.escape.window="open = false">
            <p class="mb-2 font-semibold">{{ __('transactions.fields.photo') }}</p>
            <button type="button" class="block w-full" x-on:click="open = true; zoom = 1" aria-label="{{ __('approvals.open_photo') }}">
                <img src="{{ $transaction->receiptUrl() }}" alt="{{ __('transactions.fields.photo') }}"
                     class="max-h-96 w-full rounded-lg border border-slate-200 bg-white object-contain">
            </button>
            <p class="mt-1 text-sm text-slate-600">{{ __('transactions.tap_to_zoom') }}</p>

            <template x-teleport="body">
                <div x-show="open" x-cloak class="fixed inset-0 z-50 flex flex-col bg-black" role="dialog" aria-modal="true">
                    <div class="flex items-center justify-between gap-2 p-2" dir="ltr">
                        <div class="flex gap-2">
                            <button type="button" class="btn-secondary min-w-12" x-on:click="zoom = Math.max(1, zoom - 1)" aria-label="{{ __('approvals.zoom_out') }}">−</button>
                            <span class="flex min-w-12 items-center justify-center font-semibold text-white" x-text="zoom + '×'"></span>
                            <button type="button" class="btn-secondary min-w-12" x-on:click="zoom = Math.min(4, zoom + 1)" aria-label="{{ __('approvals.zoom_in') }}">+</button>
                        </div>
                        <button type="button" class="btn-secondary" x-on:click="open = false">{{ __('approvals.close') }}</button>
                    </div>
                    <div class="flex-1 overflow-auto" style="touch-action: pan-x pan-y pinch-zoom">
                        <img src="{{ $transaction->receiptUrl() }}" alt="{{ __('transactions.fields.photo') }}"
                             class="mx-auto max-w-none" x-bind:style="`width: ${zoom * 100}%`">
                    </div>
                </div>
            </template>
        </div>
    @endif

    <div class="card mb-4">
        <p class="mb-2 font-semibold">{{ __('transactions.fields.items') }}</p>
        <ul class="divide-y divide-slate-200">
            @foreach ($transaction->lines->sortBy(fn ($l) => [$l->item->sort_order, $l->item_id]) as $line)
                <li class="flex justify-between gap-3 py-2">
                    <bdi>{{ $line->item->name }}</bdi>
                    <span class="font-semibold" dir="ltr">{{ Quantity::format($line->quantity) }} {{ $line->item->unit->value }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 font-semibold">
            {{ __('transactions.total_line', ['items' => $transaction->lines->count(), 'units' => Quantity::format($transaction->lines->sum('quantity'))]) }}
        </p>
    </div>

    {{-- Approve / Reject (Manager, pending, not own entry) --}}
    @if ($canReview)
        <div class="card mb-4 border-amber-300" x-data="{ rejecting: @js($errors->has('reason')) }">
            <p class="mb-3 font-semibold">{{ __('approvals.decision') }}</p>
            @error('approve')
                <div class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-900" role="alert">
                    @foreach ($errors->get('approve') as $msg) <p>{{ $msg }}</p> @endforeach
                </div>
            @enderror

            <div x-show="! rejecting" class="grid grid-cols-2 gap-3">
                <form method="POST" action="{{ route('approvals.approve', $transaction) }}"
                      onsubmit="return confirm(@js(__('approvals.confirm_approve', ['reference' => $transaction->reference])))">
                    @csrf
                    <button type="submit" class="btn w-full bg-green-700 text-white hover:bg-green-800 focus:ring-green-600">
                        {{ __('approvals.approve') }}
                    </button>
                </form>
                <button type="button" class="btn-danger" x-on:click="rejecting = true">{{ __('approvals.reject') }}</button>
            </div>

            <form x-show="rejecting" x-cloak method="POST" action="{{ route('approvals.reject', $transaction) }}" class="space-y-3">
                @csrf
                <label for="reason" class="label">{{ __('approvals.reason') }}</label>
                <textarea id="reason" name="reason" rows="3" minlength="5" maxlength="500" required dir="auto"
                          @class(['input', 'input-error' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                <p class="text-sm text-slate-600">{{ __('approvals.reason_hint') }}</p>
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" class="btn-secondary" x-on:click="rejecting = false">{{ __('transactions.back') }}</button>
                    <button type="submit" class="btn-danger">{{ __('approvals.reject_send') }}</button>
                </div>
            </form>
        </div>
    @elseif (auth()->user()->can(P::TransactionsApprove) && $transaction->status === TransactionStatus::Pending)
        <div class="mb-4 rounded-lg bg-amber-50 p-3 text-amber-900">{{ __('approvals.own_entry') }}</div>
    @endif

    @can('update', $transaction)
        <div class="mb-4 grid grid-cols-2 gap-3">
            <a href="{{ route('transactions.edit', $transaction) }}" class="btn-primary">{{ __('transactions.edit') }}</a>
            <form method="POST" action="{{ route('transactions.destroy', $transaction) }}"
                  onsubmit="return confirm(@js(__('transactions.confirm_delete')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-danger w-full">{{ __('transactions.delete') }}</button>
            </form>
        </div>
    @endcan

    {{-- Status timeline --}}
    @if ($transaction->history->isNotEmpty())
        <div class="card">
            <p class="mb-3 font-semibold">{{ __('approvals.timeline') }}</p>
            <ol class="relative space-y-4 border-s-2 border-slate-200 ps-5">
                @foreach ($transaction->history as $h)
                    <li class="relative">
                        <span class="absolute -start-[27px] top-1 size-3 rounded-full border-2 border-white
                                     {{ match ($h->to_status) { TransactionStatus::Approved => 'bg-green-600', TransactionStatus::Rejected => 'bg-red-600', TransactionStatus::Pending => 'bg-amber-500', default => 'bg-slate-400' } }}"></span>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-status-badge :status="$h->to_status" />
                            <span class="text-sm text-slate-600">{{ $h->user->name }} · <span dir="ltr">{{ $h->created_at->timezone($tz)->format('Y-m-d H:i') }}</span></span>
                        </div>
                        @if ($h->comment)
                            <p class="mt-1 rounded-lg bg-slate-50 p-2 text-sm"><bdi>{{ $h->comment }}</bdi></p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
</x-layouts.app>
