<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Enums\Unit;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\TransactionStatusHistory;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Counting;
use App\Support\Quantity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Saving and submitting transactions (spec sections 5 and 6, Phase 0 decisions #10/#11).
 *
 * - Drafts and Submit go through the SAME field checks (decision #10).
 * - Submit additionally checks stock: an export cannot exceed warehouse stock,
 *   a return cannot exceed what the team holds. (Approval re-checks this in Phase 3.)
 * - The reference number is given at first Submit and kept afterwards (decision #11).
 * - Fields that do not apply to the chosen type are always cleared before saving.
 * - Only lines with a quantity above 0 are saved.
 *
 * Input array keys: type, team_id, other_team_name, imported_from, transaction_date,
 * quantities [item_id => text], photo (UploadedFile|null).
 */
class TransactionWorkflow
{
    public function __construct(
        private readonly StockService $stock,
        private readonly ReceiptImageService $images,
    ) {}

    public function saveDraft(User $user, array $input, ?Transaction $existing = null): Transaction
    {
        $data = $this->validate($input, $existing);

        return $this->persist($user, $data, $existing, submit: false);
    }

    public function submit(User $user, array $input, ?Transaction $existing = null): Transaction
    {
        $data = $this->validate($input, $existing);
        $this->checkStock($data);

        return $this->persist($user, $data, $existing, submit: true);
    }

    /** Field checks + stock check without saving (used to show the summary screen). */
    public function validateForSubmit(array $input, ?Transaction $existing = null): array
    {
        $data = $this->validate($input, $existing);
        $this->checkStock($data);

        return $data;
    }

    public function delete(User $user, Transaction $transaction): void
    {
        $this->assertEditable($transaction);

        DB::transaction(function () use ($user, $transaction) {
            AuditLogger::record('deleted', $transaction, $this->snapshot($transaction), null, $user->id);
            $transaction->delete();
        });

        $this->images->delete($transaction->receipt_image_path);
    }

    // ---------------------------------------------------------------- validation

    /**
     * Checks every field rule from spec section 5. Returns clean data:
     * type (enum), team (Team|null), other_team_name, imported_from, transaction_date (string),
     * lines (Collection item_id => float), photo (UploadedFile|null).
     */
    public function validate(array $input, ?Transaction $existing = null): array
    {
        $type = TransactionType::tryFrom((string) ($input['type'] ?? ''));
        $today = now(config('app.display_timezone'))->toDateString();
        $needsTeam = in_array($type, [TransactionType::Export, TransactionType::Return], true);

        // Teams/items that are inactive may only stay on a transaction that already uses them.
        $allowedTeamIds = Team::active()->pluck('id')->push($existing?->team_id)->filter()->all();

        $validator = Validator::make($input, [
            'type' => ['required', new Enum(TransactionType::class)],
            'team_id' => $needsTeam ? ['required', 'integer', 'in:'.implode(',', $allowedTeamIds)] : ['nullable'],
            'imported_from' => $type === TransactionType::Import ? ['required', 'string', 'max:150'] : ['nullable'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'photo' => [$existing?->receipt_image_path ? 'nullable' : 'required', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'transaction_date.before_or_equal' => __('transactions.errors.future_date'),
            'photo.mimes' => __('transactions.errors.photo_type'),
            'photo.required' => __('transactions.errors.photo_required'),
        ], [
            'type' => __('transactions.fields.type'),
            'team_id' => __('transactions.fields.team'),
            'imported_from' => __('transactions.fields.imported_from'),
            'transaction_date' => __('transactions.fields.date'),
            'photo' => __('transactions.fields.photo'),
        ]);

        $errors = $validator->errors();
        $team = $needsTeam && ! $errors->has('team_id') ? Team::find($input['team_id']) : null;

        // "Other" needs a typed team name.
        $otherName = null;
        if ($team?->is_other) {
            $otherName = StockService::normaliseOtherName((string) ($input['other_team_name'] ?? ''));
            if ($otherName === '') {
                $errors->add('other_team_name', __('transactions.errors.other_name_required'));
            } elseif (mb_strlen($otherName) > 100) {
                $errors->add('other_team_name', __('validation.max.string', ['attribute' => __('transactions.fields.other_team_name'), 'max' => 100]));
            }
        }

        $lines = $this->validateLines($input['quantities'] ?? [], $existing, $errors);

        if ($errors->isNotEmpty()) {
            throw ValidationException::withMessages($errors->toArray());
        }

        return [
            'type' => $type,
            'team' => $team,
            'other_team_name' => $otherName,
            'imported_from' => $type === TransactionType::Import ? trim((string) $input['imported_from']) : null,
            'transaction_date' => $input['transaction_date'],
            'lines' => $lines,
            'photo' => $input['photo'] instanceof UploadedFile ? $input['photo'] : null,
        ];
    }

    /**
     * Quantities: at least one above 0; 0 to 100,000; whole numbers unless the item is in metres (max 2 decimals).
     *
     * @return Collection<int, float> item_id => quantity (only > 0)
     */
    private function validateLines(mixed $quantities, ?Transaction $existing, $errors): Collection
    {
        $quantities = is_array($quantities) ? $quantities : [];
        $existingItemIds = $existing ? $existing->lines()->pluck('item_id')->all() : [];
        $items = Item::whereIn('id', array_keys($quantities))->get()->keyBy('id');
        $lines = collect();

        foreach ($quantities as $itemId => $raw) {
            $text = Quantity::normalise($raw);
            if ($text === '' || $text === '0') {
                continue;
            }
            $key = "quantities.{$itemId}";
            $item = $items->get($itemId);

            if (! $item || (! $item->is_active && ! in_array((int) $itemId, $existingItemIds, true))) {
                $errors->add($key, __('transactions.errors.item_unavailable'));

                continue;
            }

            $pattern = $item->unit === Unit::Metres ? '/^\d+(\.\d{1,2})?$/' : '/^\d+$/';
            if (! preg_match($pattern, $text)) {
                $errors->add($key, $item->unit === Unit::Metres
                    ? __('transactions.errors.qty_decimal', ['item' => $item->name])
                    : __('transactions.errors.qty_whole', ['item' => $item->name]));

                continue;
            }

            $qty = (float) $text;
            if ($qty > Quantity::MAX) {
                $errors->add($key, __('transactions.errors.qty_max', ['item' => $item->name, 'max' => number_format(Quantity::MAX)]));

                continue;
            }
            if ($qty > 0) {
                $lines->put((int) $itemId, $qty);
            }
        }

        if ($lines->isEmpty() && ! $errors->hasAny(array_map(fn ($id) => "quantities.$id", array_keys($quantities)))) {
            $errors->add('quantities', __('transactions.errors.no_items'));
        }

        return $lines;
    }

    /** Exports cannot exceed warehouse stock; returns cannot exceed the team's holding. */
    public function checkStock(array $data): void
    {
        $available = $this->available($data['type'], $data['team'], $data['other_team_name']);
        if ($available === null) {
            return;   // imports add stock, nothing to check
        }

        $items = Item::whereIn('id', $data['lines']->keys())->get()->keyBy('id');
        $messages = [];
        foreach ($data['lines'] as $itemId => $qty) {
            $have = (float) ($available[$itemId] ?? 0);
            if ($qty > $have + 0.0001) {
                $item = $items[$itemId];
                $messages["quantities.{$itemId}"] = __(
                    $data['type'] === TransactionType::Export ? 'transactions.errors.over_stock' : 'transactions.errors.over_holding',
                    ['item' => $item->name, 'available' => Quantity::format($have), 'unit' => $item->unit->value],
                );
            }
        }

        if ($messages) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * What may be taken for this type: warehouse stock for exports, the team's holding for returns,
     * null for imports. Returns item_id => quantity.
     * Null (= no limit) for every type when stock limits are switched off (STOCK_LIMITS=false):
     * then the form shows no "in stock" numbers, and Submit and approval check no stock.
     */
    public function available(?TransactionType $type, ?Team $team, ?string $otherName): ?Collection
    {
        if (! Counting::stockLimits()) {
            return null;
        }

        return match ($type) {
            TransactionType::Export => $this->stock->warehouse(),
            TransactionType::Return => $team ? $this->stock->team($team->id, $team->is_other ? (string) $otherName : null) : collect(),
            default => null,
        };
    }

    // ---------------------------------------------------------------- saving

    private function persist(User $user, array $data, ?Transaction $existing, bool $submit): Transaction
    {
        if ($existing) {
            $this->assertEditable($existing);
        }

        $newPhotoPath = $data['photo'] ? $this->images->store($data['photo']) : null;
        $oldPhotoPath = $existing?->receipt_image_path;

        try {
            $transaction = DB::transaction(function () use ($user, $data, $existing, $submit, $newPhotoPath) {
                $tx = $existing ? Transaction::lockForUpdate()->findOrFail($existing->id) : new Transaction;
                if ($existing) {
                    $this->assertEditable($tx);   // re-check under lock (e.g. double tap on Submit)
                }

                $before = $tx->exists ? $this->snapshot($tx) : null;
                $fromStatus = $tx->exists ? $tx->status : null;

                $tx->fill([
                    'type' => $data['type'],
                    'team_id' => $data['team']?->id,
                    'other_team_name' => $data['other_team_name'],
                    'imported_from' => $data['imported_from'],
                    'transaction_date' => $data['transaction_date'],
                ]);
                if ($newPhotoPath) {
                    $tx->receipt_image_path = $newPhotoPath;
                }
                if (! $tx->exists) {
                    $tx->created_by = $user->id;
                    $tx->status = TransactionStatus::Draft;
                }
                if ($submit) {
                    $tx->status = TransactionStatus::Pending;
                    $tx->submitted_at = now();
                    $tx->reference ??= ReferenceNumber::next();
                    // Resubmitting after a rejection: the old review is kept in the status history only.
                    $tx->reviewed_by = null;
                    $tx->reviewed_at = null;
                    $tx->rejection_reason = null;
                }
                $tx->save();

                $tx->lines()->delete();
                $tx->lines()->createMany($data['lines']->map(fn ($qty, $itemId) => [
                    'item_id' => $itemId, 'quantity' => $qty,
                ])->values()->all());

                if ($fromStatus !== $tx->status) {
                    TransactionStatusHistory::create([
                        'transaction_id' => $tx->id,
                        'from_status' => $fromStatus,
                        'to_status' => $tx->status,
                        'user_id' => $user->id,
                    ]);
                }

                $tx->load('lines');
                $after = $this->snapshot($tx);
                AuditLogger::record($before ? 'updated' : 'created', $tx, $before, $after, $user->id);
                if ($submit) {
                    AuditLogger::record('submitted', $tx, ['status' => $fromStatus?->value], ['status' => 'pending', 'reference' => $tx->reference], $user->id);
                }

                return $tx;
            });
        } catch (Throwable $e) {
            $this->images->delete($newPhotoPath);   // do not leave orphan files behind
            throw $e;
        }

        if ($newPhotoPath && $oldPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $this->images->delete($oldPhotoPath);   // replaced by "Retake"
        }

        return $transaction;
    }

    /** Only Draft and Rejected transactions can be changed (spec section 6). */
    private function assertEditable(Transaction $tx): void
    {
        if (! in_array($tx->status, [TransactionStatus::Draft, TransactionStatus::Rejected], true)) {
            throw ValidationException::withMessages(['type' => __('transactions.errors.locked')]);
        }
    }

    /** Values written to the audit log. */
    private function snapshot(Transaction $tx): array
    {
        return [
            'reference' => $tx->reference,
            'type' => $tx->type?->value,
            'team_id' => $tx->team_id,
            'other_team_name' => $tx->other_team_name,
            'imported_from' => $tx->imported_from,
            'transaction_date' => $tx->transaction_date instanceof Carbon ? $tx->transaction_date->toDateString() : $tx->transaction_date,
            'status' => $tx->status?->value,
            'receipt_image_path' => $tx->receipt_image_path,
            'lines' => $tx->lines->mapWithKeys(fn ($l) => [$l->item_id => Quantity::format($l->quantity)])->all(),
        ];
    }
}
