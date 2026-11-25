<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Writes one row to the append-only audit log (spec section 10):
 * who, when, what changed (old and new values) and the IP address.
 */
class AuditLogger
{
    public static function record(
        string $action,
        ?Model $model = null,
        ?array $old = null,
        ?array $new = null,
        ?int $userId = null,
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'model' => $model ? class_basename($model) : null,
            'model_id' => $model?->getKey(),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip' => Request::ip(),
        ]);
    }
}
