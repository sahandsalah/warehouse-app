@use('App\Enums\TransactionType')
@use('App\Support\Quantity')
{{-- Transaction form (spec section 5). One screen, filled top to bottom; a summary screen before Submit. --}}
<div>
    {{-- Rejected: the Manager's reason on top of the form (spec section 6) --}}
    @if ($existing?->status === \App\Enums\TransactionStatus::Rejected && $existing->rejection_reason)
        <div class="mb-4 rounded-xl border border-red-300 bg-red-50 p-4 text-red-900" role="alert">
            <p class="font-bold">{{ __('approvals.rejected_because') }}</p>
            <p class="mt-1 whitespace-pre-line"><bdi>{{ $existing->rejection_reason }}</bdi></p>
            <p class="mt-2 text-sm">{{ __('approvals.fix_and_resend') }}</p>
        </div>
    @endif

    {{-- ======================================================= SUMMARY (before Submit) --}}
    @if ($step === 'summary')
        @php
            $t = TransactionType::from($type);
            $chosen = $items->filter(fn ($i) => Quantity::normalise($quantities[$i->id] ?? '') !== '' && (float) Quantity::normalise($quantities[$i->id]) > 0);
        @endphp
        <div class="card space-y-3">
            <h2 class="text-lg font-bold">{{ __('transactions.summary_title') }}</h2>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                <dt class="text-slate-600">{{ __('transactions.fields.type') }}</dt>
                <dd class="font-semibold">{{ $t->label() }}</dd>
                @if ($t === TransactionType::Import)
                    <dt class="text-slate-600">{{ __('transactions.fields.imported_from') }}</dt>
                    <dd class="font-semibold"><bdi>{{ $imported_from }}</bdi></dd>
                @else
                    <dt class="text-slate-600">{{ __('transactions.fields.team') }}</dt>
                    <dd class="font-semibold"><bdi>{{ $selectedTeam?->is_other ? __('settings.other_team').': '.$other_team_name : $selectedTeam?->name }}</bdi></dd>
                @endif
                <dt class="text-slate-600">{{ __('transactions.fields.date') }}</dt>
                <dd class="font-semibold" dir="ltr">{{ $transaction_date }}</dd>
            </dl>
            <div x-data="{ src: document.getElementById('receipt-preview')?.getAttribute('src') }">
                <p class="mb-1 text-slate-600">{{ __('transactions.fields.photo') }}</p>
                <img x-bind:src="src" alt="{{ __('transactions.fields.photo') }}" class="h-32 rounded-lg border border-slate-200 object-cover">
            </div>
            <div>
                <p class="mb-1 text-slate-600">{{ __('transactions.fields.items') }}</p>
                <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200">
                    @foreach ($chosen as $item)
                        <li class="flex justify-between gap-3 px-3 py-2">
                            <bdi>{{ $item->name }}</bdi>
                            <span class="font-semibold" dir="ltr">{{ Quantity::format(Quantity::normalise($quantities[$item->id])) }} {{ $item->unit->value }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 font-semibold">
                    {{ __('transactions.total_line', ['items' => $chosen->count(), 'units' => Quantity::format($chosen->sum(fn ($i) => (float) Quantity::normalise($quantities[$i->id])))]) }}
                </p>
            </div>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-3">
            <button type="button" wire:click="back" class="btn-secondary">{{ __('transactions.back') }}</button>
            <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="btn-primary">
                <span wire:loading.remove wire:target="confirm">{{ __('transactions.confirm') }}</span>
                <span wire:loading wire:target="confirm">{{ __('transactions.sending') }}</span>
            </button>
        </div>
    @endif

    {{-- ======================================================= FORM --}}
    <form wire:submit.prevent="review" @class(['space-y-5', 'hidden' => $step === 'summary']) novalidate>

        {{-- 1. Transaction type: 3 large buttons --}}
        <fieldset>
            <legend class="label">{{ __('transactions.fields.type') }}</legend>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach (TransactionType::cases() as $case)
                    <label @class(['flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 px-4 font-semibold',
                                   'border-teal-700 bg-teal-50 text-teal-900' => $type === $case->value,
                                   'border-slate-300 bg-white' => $type !== $case->value])>
                        <input type="radio" wire:model.live="type" value="{{ $case->value }}" class="size-5 accent-teal-700">
                        {{ $case->label() }}
                    </label>
                @endforeach
            </div>
            @error('type') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </fieldset>

        {{-- 2a/2b. Team (export/return), Other team name --}}
        @if (in_array($type, ['export', 'return'], true))
            <div>
                <label for="team_id" class="label">{{ __('transactions.fields.team') }}</label>
                <select id="team_id" wire:model.live="team_id" @class(['input', 'input-error' => $errors->has('team_id')])>
                    <option value="">{{ __('transactions.choose_team') }}</option>
                    @foreach ($teams as $team)
                        <option value="{{ $team->id }}">{{ $team->is_other ? __('settings.other_team') : $team->name }}</option>
                    @endforeach
                </select>
                @error('team_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            @if ($selectedTeam?->is_other)
                <div>
                    <label for="other_team_name" class="label">{{ __('transactions.fields.other_team_name') }}</label>
                    <input id="other_team_name" wire:model.blur="other_team_name" maxlength="100"
                           @class(['input', 'input-error' => $errors->has('other_team_name')])>
                    @error('other_team_name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            @endif
        @endif

        {{-- 2c. Imported from (import) --}}
        @if ($type === 'import')
            <div>
                <label for="imported_from" class="label">{{ __('transactions.fields.imported_from') }}</label>
                <input id="imported_from" wire:model="imported_from" maxlength="150" placeholder="{{ __('transactions.imported_from_hint') }}"
                       @class(['input', 'input-error' => $errors->has('imported_from')])>
                @error('imported_from') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- 3. Date (today by default, not in the future) --}}
        <div>
            <label for="transaction_date" class="label">{{ __('transactions.fields.date') }}</label>
            <input id="transaction_date" type="date" wire:model="transaction_date" max="{{ $today }}" dir="ltr"
                   @class(['input', 'input-error' => $errors->has('transaction_date')])>
            @error('transaction_date') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>

        {{-- 4. Receipt photo: camera first, gallery second; preview + Retake; upload progress --}}
        <div x-data="receiptPhoto(@js($existing?->receiptUrl()), @js([
                'unreadable' => __('transactions.errors.photo_unreadable'),
                'tooBig' => __('transactions.errors.photo_too_big'),
                'failed' => __('transactions.errors.photo_upload_failed'),
            ]))">
            <span class="label">{{ __('transactions.fields.photo') }}</span>
            <input x-ref="camera" type="file" accept="image/*" capture="environment" class="hidden" x-on:change="picked">
            <input x-ref="gallery" type="file" accept="image/*" class="hidden" x-on:change="picked">

            <template x-if="preview">
                <div class="mb-2">
                    <a x-bind:href="preview" target="_blank" rel="noopener">
                        <img id="receipt-preview" x-bind:src="preview" alt="{{ __('transactions.fields.photo') }}"
                             class="max-h-72 w-full rounded-lg border border-slate-200 bg-white object-contain">
                    </a>
                </div>
            </template>

            <div x-show="busy" class="mb-2" role="status">
                <div class="h-3 overflow-hidden rounded-full bg-slate-200">
                    <div class="h-full bg-teal-700 transition-all" x-bind:style="`width: ${progress}%`"></div>
                </div>
                <p class="mt-1 text-sm text-slate-600">{{ __('transactions.uploading') }} <span x-text="progress"></span>%</p>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <button type="button" class="btn-primary" x-on:click="open('camera')" x-bind:disabled="busy">
                    <span x-text="preview ? @js(__('transactions.retake')) : @js(__('transactions.take_photo'))"></span>
                </button>
                <button type="button" class="btn-secondary" x-on:click="open('gallery')" x-bind:disabled="busy">
                    {{ __('transactions.from_gallery') }}
                </button>
            </div>
            <p x-show="error" x-text="error" class="mt-1 text-sm text-red-700"></p>
            @error('photo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>

        {{-- 5. Items and quantities --}}
        <div x-data="itemList(@js($itemsJson), $wire.entangle('quantities'), $wire.entangle('available'))">
            <span class="label">{{ __('transactions.fields.items') }}</span>
            @if ($type === 'return' && ! $team_id)
                <p class="mb-2 rounded-lg bg-amber-50 p-2 text-sm text-amber-900">{{ __('transactions.choose_team_first') }}</p>
            @endif

            <div class="sticky top-14 z-10 -mx-4 space-y-2 bg-slate-100 px-4 py-2">
                <input type="search" x-model="search" placeholder="{{ __('transactions.search_items') }}" class="input" dir="auto">
                <div class="flex items-center justify-between gap-2">
                    <label class="flex min-h-11 items-center gap-2 text-sm">
                        <input type="checkbox" x-model="onlyWithQty" class="size-5 accent-teal-700">
                        {{ __('transactions.only_with_qty') }}
                    </label>
                    <p class="text-sm font-semibold" aria-live="polite"
                       x-text="@js(__('transactions.total_line', ['items' => '__I__', 'units' => '__U__'])).replace('__I__', countWithQty).replace('__U__', format(totalUnits))"></p>
                </div>
            </div>

            @error('quantities') <p class="mb-2 rounded-lg bg-red-50 p-2 text-sm text-red-800">{{ $message }}</p> @enderror

            <ul class="space-y-2">
                <template x-for="item in items" :key="item.id">
                    <li x-show="visible(item)" class="card p-3" x-bind:class="isOver(item) && 'border-red-500 bg-red-50'">
                        <div class="flex items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold"><bdi x-text="item.name"></bdi></p>
                                <p class="text-xs text-slate-600">
                                    <span x-text="item.unit"></span>
                                    <template x-if="availableFor(item.id) !== null">
                                        <span>· {{ $type === 'return' ? __('transactions.team_holds') : __('transactions.in_stock') }}
                                            <strong dir="ltr" x-text="format(availableFor(item.id))"></strong></span>
                                    </template>
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1" dir="ltr">
                                <button type="button" class="btn-secondary min-h-11 min-w-11 px-0 text-xl" x-on:click="step(item, -1)"
                                        aria-label="{{ __('transactions.minus') }}">−</button>
                                <input type="text" x-bind:inputmode="item.decimal ? 'decimal' : 'numeric'" autocomplete="off"
                                       class="input min-h-11 w-20 px-1 text-center font-semibold" placeholder="0"
                                       x-bind:value="quantities?.[item.id] ?? ''" x-on:input="onInput(item.id, $event)"
                                       x-bind:aria-label="item.name">
                                <button type="button" class="btn-secondary min-h-11 min-w-11 px-0 text-xl" x-on:click="step(item, 1)"
                                        aria-label="{{ __('transactions.plus') }}">+</button>
                            </div>
                        </div>
                        <p x-show="isOver(item)" class="mt-1 text-sm text-red-700">{{ __('transactions.over_available') }}</p>
                    </li>
                </template>
            </ul>

            {{-- Server-side errors per item (shown under the list, with the item name) --}}
            @foreach ($errors->getMessages() as $key => $messages)
                @if (str_starts_with($key, 'quantities.'))
                    <p class="mt-2 rounded-lg bg-red-50 p-2 text-sm text-red-800">{{ $messages[0] }}</p>
                @endif
            @endforeach

            {{-- Buttons --}}
            <div class="sticky bottom-16 z-10 -mx-4 mt-4 grid grid-cols-2 gap-3 border-t border-slate-200 bg-slate-100 px-4 py-3 md:bottom-0">
                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn-secondary">
                    <span wire:loading.remove wire:target="saveDraft">{{ __('transactions.save_draft') }}</span>
                    <span wire:loading wire:target="saveDraft">{{ __('transactions.sending') }}</span>
                </button>
                <button type="submit" wire:loading.attr="disabled" class="btn-primary" x-bind:disabled="anyOver">
                    <span wire:loading.remove wire:target="review">{{ __('transactions.submit') }}</span>
                    <span wire:loading wire:target="review">{{ __('transactions.checking') }}</span>
                </button>
            </div>
        </div>
    </form>
</div>
