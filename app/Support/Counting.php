<?php

namespace App\Support;

use App\Enums\TransactionStatus;

/** One place that answers "which transactions count?" and "are stock limits on?" (config/warehouse.php). */
class Counting
{
    /** @return list<string> status values that count in stock, holdings and reports */
    public static function statuses(): array
    {
        return config('warehouse.count_pending')
            ? [TransactionStatus::Approved->value, TransactionStatus::Pending->value]
            : [TransactionStatus::Approved->value];
    }

    public static function stockLimits(): bool
    {
        return (bool) config('warehouse.stock_limits');
    }
}
