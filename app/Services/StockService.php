<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Support\Counting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stock balances (spec section 7), always calculated from APPROVED transaction lines,
 * never from stored running totals:
 *   Warehouse stock = Imported − Exported + Returned
 *   Team holding    = Exported to team − Returned by team
 * "Other" team holdings are grouped by the typed team name.
 */
class StockService
{
    /**
     * Current warehouse stock per item id.
     *
     * @return Collection<int, float> item_id => quantity
     */
    public function warehouse(): Collection
    {
        return $this->approvedLines()
            ->selectRaw('tl.item_id, SUM(CASE t.type WHEN ? THEN tl.quantity WHEN ? THEN -tl.quantity WHEN ? THEN tl.quantity ELSE 0 END) AS qty', [
                TransactionType::Import->value, TransactionType::Export->value, TransactionType::Return->value,
            ])
            ->groupBy('tl.item_id')
            ->pluck('qty', 'tl.item_id')
            ->map(fn ($q) => round((float) $q, 2));
    }

    /**
     * What one team holds now, per item id. For the "Other" team pass the typed name.
     *
     * @return Collection<int, float> item_id => quantity
     */
    public function team(int $teamId, ?string $otherTeamName = null): Collection
    {
        $query = $this->approvedLines()->where('t.team_id', $teamId);

        if ($otherTeamName !== null) {
            $query->where('t.other_team_name', self::normaliseOtherName($otherTeamName));
        }

        return $query
            ->selectRaw('tl.item_id, SUM(CASE t.type WHEN ? THEN tl.quantity WHEN ? THEN -tl.quantity ELSE 0 END) AS qty', [
                TransactionType::Export->value, TransactionType::Return->value,
            ])
            ->groupBy('tl.item_id')
            ->pluck('qty', 'tl.item_id')
            ->map(fn ($q) => round((float) $q, 2));
    }

    /**
     * Warehouse stock screen (and the "stock on a date" report when $asOf is given): per item id the approved Imported, Exported, Returned totals and Current stock.
     *
     * @return Collection<int, array{imported: float, exported: float, returned: float, current: float}>
     */
    public function warehouseSummary(?string $asOf = null): Collection
    {
        return $this->approvedLines($asOf)
            ->selectRaw('tl.item_id,
                SUM(CASE WHEN t.type = ? THEN tl.quantity ELSE 0 END) AS imported,
                SUM(CASE WHEN t.type = ? THEN tl.quantity ELSE 0 END) AS exported,
                SUM(CASE WHEN t.type = ? THEN tl.quantity ELSE 0 END) AS returned', [
                TransactionType::Import->value, TransactionType::Export->value, TransactionType::Return->value,
            ])
            ->groupBy('tl.item_id')
            ->get()
            ->mapWithKeys(function ($r) {
                $in = round((float) $r->imported, 2);
                $out = round((float) $r->exported, 2);
                $back = round((float) $r->returned, 2);

                return [(int) $r->item_id => [
                    'imported' => $in, 'exported' => $out, 'returned' => $back,
                    'current' => round($in - $out + $back, 2),
                ]];
            });
    }

    /**
     * Every non-zero team holding, one row per (team, typed Other name, item).
     * "holder" is the team id, or "other:<name>" for the Other team grouped by typed name.
     *
     * @return Collection<int, object{holder: string, team_id: int, other_team_name: ?string, item_id: int, qty: float}>
     */
    public function allHoldings(?string $asOf = null): Collection
    {
        return $this->approvedLines($asOf)
            ->whereIn('t.type', [TransactionType::Export->value, TransactionType::Return->value])
            ->leftJoin('teams as tm', 'tm.id', '=', 't.team_id')
            ->selectRaw('t.team_id, CASE WHEN tm.is_other = 1 THEN t.other_team_name ELSE NULL END AS other_name, tl.item_id,
                SUM(CASE t.type WHEN ? THEN tl.quantity ELSE -tl.quantity END) AS qty', [TransactionType::Export->value])
            ->groupBy('t.team_id', 'other_name', 'tl.item_id')
            ->get()
            ->map(fn ($r) => (object) [
                'holder' => $r->other_name !== null ? 'other:'.$r->other_name : (string) $r->team_id,
                'team_id' => (int) $r->team_id,
                'other_team_name' => $r->other_name,
                'item_id' => (int) $r->item_id,
                'qty' => round((float) $r->qty, 2),
            ])
            ->filter(fn ($r) => abs($r->qty) > 0.0001)
            ->values();
    }

    /**
     * Movement history of one item: every approved line, newest first.
     */
    public function itemMovements(int $itemId)
    {
        return $this->approvedLines()
            ->where('tl.item_id', $itemId)
            ->leftJoin('teams as tm', 'tm.id', '=', 't.team_id')
            ->leftJoin('users as rv', 'rv.id', '=', 't.reviewed_by')
            ->select([
                't.id as transaction_id', 't.reference', 't.type', 't.transaction_date', 't.imported_from',
                't.other_team_name', 'tm.name as team_name', 'tm.is_other', 'rv.name as approved_by', 'tl.quantity', 't.status',
            ])
            ->orderByDesc('t.transaction_date')
            ->orderByDesc('t.id');
    }

    /** Typed "Other" team names are trimmed and inner spaces collapsed before saving and comparing. */
    public static function normaliseOtherName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name));
    }

    /**
     * Approved lines, optionally only those dated on or before $asOf (Y-m-d).
     * "Stock on a date" uses the transaction date (Phase 0 decision #13).
     */
    private function approvedLines(?string $asOf = null)
    {
        return DB::table('transaction_lines as tl')
            ->join('transactions as t', 't.id', '=', 'tl.transaction_id')
            ->whereIn('t.status', Counting::statuses())   // approved only, or approved + pending (config/warehouse.php)
            ->when($asOf, fn ($q) => $q->whereDate('t.transaction_date', '<=', $asOf));
    }
}
