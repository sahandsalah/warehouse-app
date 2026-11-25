<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\TransactionStatus;
use App\Models\Item;
use App\Models\Transaction;
use App\Models\TransactionStatusHistory;
use App\Models\User;
use App\Notifications\TransactionReviewed;
use App\Support\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approve / reject (spec section 6).
 *
 * - Only a Manager, only a Pending transaction, and never their own entry (checked here on the server).
 * - Approve re-checks stock at that moment, because other transactions may have been approved since Submit.
 *   The item rows are locked while checking, so two approvals of the same items run one after the other
 *   and stock can never go below zero.
 * - Reject needs a reason of at least 5 characters.
 * - Each review is written to the status history, the audit log, and the Controller's notifications.
 */
class ApprovalService
{
    public function __construct(private readonly TransactionWorkflow $workflow) {}

    public function approve(User $manager, Transaction $transaction): Transaction
    {
        $tx = DB::transaction(function () use ($manager, $transaction) {
            $tx = $this->lockPending($manager, $transaction);
            $lines = $tx->lines()->pluck('quantity', 'item_id')->map(fn ($q) => (float) $q);

            // Lock the items involved so a parallel approval waits until this one is finished.
            Item::whereIn('id', $lines->keys())->lockForUpdate()->get();

            try {
                $this->workflow->checkStock([
                    'type' => $tx->type,
                    'team' => $tx->team,
                    'other_team_name' => $tx->other_team_name,
                    'lines' => $lines,
                ]);
            } catch (ValidationException $e) {
                // One clear message per item, under a single "approve" key for the approval screen.
                throw ValidationException::withMessages(['approve' => array_merge(
                    [__('approvals.stock_changed')],
                    collect($e->errors())->flatten()->all(),
                )]);
            }

            $this->review($manager, $tx, TransactionStatus::Approved, null);

            return $tx;
        });

        $tx->creator->notify(new TransactionReviewed($tx));

        return $tx;
    }

    public function reject(User $manager, Transaction $transaction, string $reason): Transaction
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => __('approvals.reason_min')]);
        }
        if (mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => __('approvals.reason'), 'max' => 500])]);
        }

        $tx = DB::transaction(function () use ($manager, $transaction, $reason) {
            $tx = $this->lockPending($manager, $transaction);
            $this->review($manager, $tx, TransactionStatus::Rejected, $reason);

            return $tx;
        });

        $tx->creator->notify(new TransactionReviewed($tx));

        return $tx;
    }

    private function lockPending(User $manager, Transaction $transaction): Transaction
    {
        if (! $manager->can(Permission::TransactionsApprove)) {
            throw new AuthorizationException;
        }

        $tx = Transaction::with(['team', 'creator'])->lockForUpdate()->findOrFail($transaction->id);

        if ($tx->created_by === $manager->id) {
            throw new AuthorizationException(__('approvals.own_entry'));
        }
        if ($tx->status !== TransactionStatus::Pending) {
            throw ValidationException::withMessages(['approve' => __('approvals.not_pending')]);
        }

        return $tx;
    }

    private function review(User $manager, Transaction $tx, TransactionStatus $to, ?string $reason): void
    {
        $tx->update([
            'status' => $to,
            'reviewed_by' => $manager->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);

        TransactionStatusHistory::create([
            'transaction_id' => $tx->id,
            'from_status' => TransactionStatus::Pending,
            'to_status' => $to,
            'user_id' => $manager->id,
            'comment' => $reason,
        ]);

        AuditLogger::record(
            $to === TransactionStatus::Approved ? 'approved' : 'rejected',
            $tx,
            ['status' => 'pending'],
            array_filter(['status' => $to->value, 'reference' => $tx->reference, 'reason' => $reason]),
            $manager->id,
        );
    }
}
