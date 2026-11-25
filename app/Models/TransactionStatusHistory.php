<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'transaction_status_history';

    protected $fillable = ['transaction_id', 'from_status', 'to_status', 'user_id', 'comment'];

    protected function casts(): array
    {
        return [
            'from_status' => TransactionStatus::class,
            'to_status' => TransactionStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
