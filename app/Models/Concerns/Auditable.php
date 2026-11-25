<?php

namespace App\Models\Concerns;

use App\Support\AuditLogger;

/**
 * Logs every create, update and delete of the model to the audit log.
 * Secret columns (passwords, tokens) are never written; a change shows as "(changed)".
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            AuditLogger::record('created', $model, null, static::auditValues($model->getAttributes()));
        });

        static::updated(function ($model) {
            $changes = array_diff_key($model->getChanges(), array_flip(static::auditIgnored()));
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($model->getOriginal(), $changes);
            AuditLogger::record('updated', $model, static::auditValues($old), static::auditValues($changes));
        });

        static::deleted(function ($model) {
            AuditLogger::record('deleted', $model, static::auditValues($model->getAttributes()), null);
        });
    }

    /** Columns that are not worth logging. */
    protected static function auditIgnored(): array
    {
        return ['updated_at', 'created_at', 'last_login_at'];
    }

    /** Columns whose values must never appear in the log. */
    protected static function auditSecret(): array
    {
        return ['password', 'remember_token'];
    }

    protected static function auditValues(array $values): array
    {
        $values = array_diff_key($values, array_flip(static::auditIgnored()));
        unset($values['remember_token']);
        foreach (static::auditSecret() as $secret) {
            if (array_key_exists($secret, $values)) {
                $values[$secret] = '(changed)';
            }
        }

        // Enums and dates → plain values so they store cleanly as JSON.
        return array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v, $values);
    }
}
