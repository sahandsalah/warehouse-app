<?php

namespace App\Reports;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Services\StockService;
use App\Support\Counting;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * The 5 reports from spec section 10 (Manager and Auditor), each limited by a date range:
 *   register       – every transaction (not drafts) with its lines, status, created by and approved by
 *   stock_on_date  – warehouse stock on the "to" date (approved, by transaction date)
 *   team_holdings  – what each team held on the "to" date, plus the items × teams matrix
 *   team_movements – exported vs returned per team and item within the period (approved)
 *   imports        – approved imports per source and item within the period
 */
class ReportService
{
    public const KEYS = ['register', 'stock_on_date', 'team_holdings', 'team_movements', 'imports'];

    /** Reports offered now: "stock on a date" is hidden when stock limits are off (no opening stock). */
    public static function available(): array
    {
        return array_values(array_filter(self::KEYS, fn ($k) => $k !== 'stock_on_date' || Counting::stockLimits()));
    }

    public function __construct(private readonly StockService $stock) {}

    public function build(string $key, string $from, string $to): Report
    {
        // Left-to-right marks keep dates like 2026-11-30 from being reordered inside Kurdish (RTL) text.
        $ltr = fn (string $d) => "\u{200E}{$d}\u{200E}";
        $period = __('reports.period', ['from' => $ltr($from), 'to' => $ltr($to)]);
        $asOf = __('reports.as_of', ['date' => $ltr($to)]);

        return match ($key) {
            'register' => $this->register($from, $to, $period),
            'stock_on_date' => $this->stockOnDate($to, $asOf),
            'team_holdings' => $this->teamHoldings($to, $asOf),
            'team_movements' => $this->teamMovements($from, $to, $period),
            'imports' => $this->imports($from, $to, $period),
        };
    }

    private function register(string $from, string $to, string $period): Report
    {
        $tz = config('app.display_timezone');
        $txs = Transaction::with(['lines.item', 'team', 'creator', 'reviewer'])
            ->where('status', '!=', TransactionStatus::Draft->value)
            ->whereBetween('transaction_date', [$from, $to])
            ->orderBy('transaction_date')->orderBy('id')
            ->get();

        $rows = [];
        foreach ($txs as $tx) {
            foreach ($tx->lines->sortBy(fn ($l) => [$l->item->sort_order, $l->item_id]) as $line) {
                $rows[] = [
                    'reference' => $tx->reference,
                    'date' => $tx->transaction_date->format('Y-m-d'),
                    'type' => $tx->type->label(),
                    'party' => $this->party($tx->type, $tx->imported_from, $tx->team?->name, (bool) $tx->team?->is_other, $tx->other_team_name),
                    'item' => $line->item->name,
                    'qty' => (float) $line->quantity,
                    'unit' => $line->item->unit->value,
                    'status' => $tx->status->label(),
                    'created_by' => $tx->creator->name,
                    'approved_by' => $tx->status === TransactionStatus::Approved ? $tx->reviewer?->name : '',
                    'approved_at' => $tx->status === TransactionStatus::Approved ? $tx->reviewed_at?->timezone($tz)->format('Y-m-d H:i') : '',
                ];
            }
        }

        return new Report('register', __('reports.register'), $period, [
            'reference' => __('reports.col.reference'), 'date' => __('transactions.fields.date'),
            'type' => __('transactions.fields.type'), 'party' => __('reports.col.party'),
            'item' => __('transactions.item'), 'qty' => __('reports.col.qty'), 'unit' => __('settings.unit'),
            'status' => __('reports.col.status'), 'created_by' => __('transactions.created_by'),
            'approved_by' => __('approvals.approved_by'), 'approved_at' => __('reports.col.approved_at'),
        ], $rows, ['qty']);
    }

    private function stockOnDate(string $date, string $asOf): Report
    {
        $summary = $this->stock->warehouseSummary($date);
        $rows = [];
        foreach (Item::ordered()->get() as $item) {
            $s = $summary[$item->id] ?? null;
            if (! $s && ! $item->is_active) {
                continue;
            }
            $rows[] = [
                'item' => $item->name, 'unit' => $item->unit->value,
                'imported' => $s['imported'] ?? 0.0, 'exported' => $s['exported'] ?? 0.0,
                'returned' => $s['returned'] ?? 0.0, 'current' => $s['current'] ?? 0.0,
            ];
        }

        return new Report('stock_on_date', __('reports.stock_on_date'), $asOf, [
            'item' => __('transactions.item'), 'unit' => __('settings.unit'),
            'imported' => __('stock.imported'), 'exported' => __('stock.exported'),
            'returned' => __('stock.returned'), 'current' => __('stock.current'),
        ], $rows, ['imported', 'exported', 'returned', 'current']);
    }

    private function teamHoldings(string $date, string $asOf): Report
    {
        $holdings = $this->stock->allHoldings($date);
        $items = Item::ordered()->get()->keyBy('id');
        $holderLabels = $this->holderLabels($holdings);
        // PHP turns numeric-string array keys ("12") into integers, so compare holder keys as strings.
        $holderKeys = array_map('strval', array_keys($holderLabels));

        $rows = $holdings
            ->sortBy(fn ($h) => [array_search($h->holder, $holderKeys, true), $items[$h->item_id]->sort_order])
            ->map(fn ($h) => [
                'team' => $holderLabels[$h->holder], 'item' => $items[$h->item_id]->name,
                'qty' => $h->qty, 'unit' => $items[$h->item_id]->unit->value,
            ])->values()->all();

        // Matrix: items down, teams across.
        $matrixColumns = ['item' => __('transactions.item')] + $holderLabels;
        $matrixRows = [];
        foreach ($items->whereIn('id', $holdings->pluck('item_id')->unique()) as $item) {
            $row = ['item' => $item->name];
            foreach ($holderKeys as $holder) {
                $row[$holder] = (float) ($holdings->first(fn ($h) => $h->holder === $holder && $h->item_id === $item->id)?->qty ?? 0);
            }
            $matrixRows[] = $row;
        }

        return new Report('team_holdings', __('reports.team_holdings'), $asOf, [
            'team' => __('transactions.fields.team'), 'item' => __('transactions.item'),
            'qty' => __('reports.col.qty'), 'unit' => __('settings.unit'),
        ], $rows, ['qty'], null, [
            'title' => __('stock.matrix'), 'columns' => $matrixColumns, 'rows' => $matrixRows,
        ]);
    }

    private function teamMovements(string $from, string $to, string $period): Report
    {
        $data = $this->approvedLinesIn($from, $to)
            ->whereIn('t.type', [TransactionType::Export->value, TransactionType::Return->value])
            ->leftJoin('teams as tm', 'tm.id', '=', 't.team_id')
            ->selectRaw('t.team_id, CASE WHEN tm.is_other = 1 THEN t.other_team_name ELSE NULL END AS other_name, tl.item_id,
                SUM(CASE WHEN t.type = ? THEN tl.quantity ELSE 0 END) AS exported,
                SUM(CASE WHEN t.type = ? THEN tl.quantity ELSE 0 END) AS returned',
                [TransactionType::Export->value, TransactionType::Return->value])
            ->groupBy('t.team_id', 'other_name', 'tl.item_id')
            ->get();

        $items = Item::ordered()->get()->keyBy('id');
        $teams = Team::ordered()->get()->keyBy('id');
        $rows = $data->map(function ($r) use ($items, $teams) {
            $team = $teams[$r->team_id];
            $ex = round((float) $r->exported, 2);
            $re = round((float) $r->returned, 2);

            return [
                '_sort' => [$team->sort_order, mb_strtolower((string) $r->other_name), $items[$r->item_id]->sort_order],
                'team' => $r->other_name !== null ? __('settings.other_team').': '.$r->other_name : $team->name,
                'item' => $items[$r->item_id]->name, 'unit' => $items[$r->item_id]->unit->value,
                'exported' => $ex, 'returned' => $re, 'net' => round($ex - $re, 2),
            ];
        })->sortBy('_sort')->map(fn ($r) => array_diff_key($r, ['_sort' => 1]))->values()->all();

        return new Report('team_movements', __('reports.team_movements'), $period, [
            'team' => __('transactions.fields.team'), 'item' => __('transactions.item'), 'unit' => __('settings.unit'),
            'exported' => __('stock.exported'), 'returned' => __('stock.returned'), 'net' => __('reports.col.net'),
        ], $rows, ['exported', 'returned', 'net']);
    }

    private function imports(string $from, string $to, string $period): Report
    {
        // Sources are typed by hand: group ignoring extra spaces and upper/lower case.
        $data = $this->approvedLinesIn($from, $to)
            ->where('t.type', TransactionType::Import->value)
            ->selectRaw('TRIM(t.imported_from) AS source, tl.item_id, SUM(tl.quantity) AS qty, COUNT(DISTINCT t.id) AS receipts')
            ->groupBy('source', 'tl.item_id')
            ->get();

        $items = Item::ordered()->get()->keyBy('id');
        $rows = $data
            ->sortBy(fn ($r) => [mb_strtolower($r->source), $items[$r->item_id]->sort_order])
            ->map(fn ($r) => [
                'source' => $r->source, 'item' => $items[$r->item_id]->name,
                'qty' => round((float) $r->qty, 2), 'unit' => $items[$r->item_id]->unit->value,
                'receipts' => (int) $r->receipts,
            ])->values()->all();

        return new Report('imports', __('reports.imports'), $period, [
            'source' => __('transactions.fields.imported_from'), 'item' => __('transactions.item'),
            'qty' => __('reports.col.qty'), 'unit' => __('settings.unit'), 'receipts' => __('reports.col.receipts'),
        ], $rows, ['qty', 'receipts']);
    }

    // ------------------------------------------------------------ helpers

    private function approvedLinesIn(string $from, string $to)
    {
        return DB::table('transaction_lines as tl')
            ->join('transactions as t', 't.id', '=', 'tl.transaction_id')
            ->whereIn('t.status', Counting::statuses())
            ->whereBetween('t.transaction_date', [$from, $to]);
    }

    private function party(TransactionType $type, ?string $source, ?string $team, bool $isOther, ?string $otherName): string
    {
        return match (true) {
            $type === TransactionType::Import => (string) $source,
            $isOther => __('settings.other_team').': '.$otherName,
            default => (string) $team,
        };
    }

    /** @return array<string, string> holder key => label, in team order, "Other" names last */
    private function holderLabels($holdings): array
    {
        $teams = Team::ordered()->get();
        $labels = [];
        foreach ($teams as $team) {
            if (! $team->is_other && $holdings->contains('holder', (string) $team->id)) {
                $labels[(string) $team->id] = $team->name;
            }
        }
        foreach ($holdings->whereNotNull('other_team_name')->unique('holder')->sortBy(fn ($h) => mb_strtolower($h->other_team_name)) as $h) {
            $labels[$h->holder] = __('settings.other_team').': '.$h->other_team_name;
        }

        return $labels;
    }

    /** Numbers shown as text on screen and in PDF ("12.5", "3"). */
    public static function display(mixed $value): string
    {
        return is_float($value) || is_int($value) ? Quantity::format($value) : (string) $value;
    }
}
