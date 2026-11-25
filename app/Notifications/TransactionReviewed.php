<?php

namespace App\Notifications;

use App\Models\Transaction;
use Illuminate\Notifications\Notification;

/**
 * In-app notification to the Inventory Controller when their transaction is approved or rejected
 * (spec section 6). Stored in the database only — no email or SMS (Phase 0 decision #4).
 * The text is built when shown, so it appears in the reader's current language.
 */
class TransactionReviewed extends Notification
{
    public function __construct(private readonly Transaction $transaction) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'transaction_id' => $this->transaction->id,
            'reference' => $this->transaction->reference,
            'status' => $this->transaction->status->value,
            'reason' => $this->transaction->rejection_reason,
        ];
    }
}
