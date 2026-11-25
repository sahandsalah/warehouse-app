<?php

namespace App\Services;

use App\Models\Transaction;

/**
 * Reference numbers like WH-2026-000123, given at first Submit (Phase 0 decision #11),
 * numbered per year (Baghdad time). Must be called inside a DB transaction: the row lock
 * on the year's highest number stops two people getting the same reference.
 */
class ReferenceNumber
{
    public static function next(): string
    {
        $year = now(config('app.display_timezone'))->year;
        $prefix = "WH-{$year}-";

        $last = Transaction::query()
            ->where('reference', 'like', $prefix.'%')
            ->orderByDesc('reference')
            ->lockForUpdate()
            ->value('reference');

        $number = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
