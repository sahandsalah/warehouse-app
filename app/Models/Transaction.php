<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A warehouse movement. In Phase 1 only the table and model exist;
 * the form (Phase 2) and approval workflow (Phase 3) build on it.
 */
class Transaction extends Model
{
    protected $fillable = [
        'reference', 'type', 'team_id', 'other_team_name', 'imported_from', 'transaction_date',
        'receipt_image_path', 'status', 'created_by', 'submitted_at', 'reviewed_by', 'reviewed_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'transaction_date' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Address of the receipt photo. The ?v= part changes whenever the stored file changes (Retake),
     * so phones never show an old cached photo for this transaction.
     */
    public function receiptUrl(): ?string
    {
        return $this->receipt_image_path
            ? route('transactions.receipt', ['transaction' => $this, 'v' => substr(md5($this->receipt_image_path), 0, 10)])
            : null;
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransactionLine::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TransactionStatusHistory::class)->orderBy('created_at');
    }
}
