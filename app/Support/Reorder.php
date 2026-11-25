<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Moves a row one place up or down in a list ordered by sort_order
 * by swapping sort_order with its neighbour (big tap-friendly arrows, no drag and drop).
 */
class Reorder
{
    public static function move(Model $model, Builder $scope, string $direction): void
    {
        abort_unless(in_array($direction, ['up', 'down'], true), 404);

        DB::transaction(function () use ($model, $scope, $direction) {
            $list = $scope->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();
            $index = $list->search(fn ($row) => $row->is($model));
            $swapWith = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || ! isset($list[$swapWith])) {
                return;
            }

            // Renumber in steps of 10 so equal sort_order values cannot block a swap.
            $ordered = $list->all();
            [$ordered[$index], $ordered[$swapWith]] = [$ordered[$swapWith], $ordered[$index]];
            foreach ($ordered as $i => $row) {
                $newOrder = ($i + 1) * 10;
                if ($row->sort_order !== $newOrder) {
                    $row->update(['sort_order' => $newOrder]);
                }
            }
        });
    }
}
