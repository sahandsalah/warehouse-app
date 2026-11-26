<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Team;
use App\Services\StockService;
use App\Support\Counting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Stock screens (spec section 7), for every role (stock.view):
 * warehouse stock, team holdings, the items × teams matrix, and each item's movement history.
 * Numbers come from the transactions that count (approved, or approved + pending: config/warehouse.php).
 * With STOCK_LIMITS=false the warehouse stock screen is hidden and Stock opens on team holdings.
 */
class StockController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    /** One row per item: Imported, Exported, Returned, Current. Inactive items are shown only if they have stock. */
    public function warehouse(Request $request): View|RedirectResponse
    {
        if (! Counting::stockLimits()) {
            return redirect()->route('stock.teams');
        }

        $summary = $this->stock->warehouseSummary();
        $empty = ['imported' => 0.0, 'exported' => 0.0, 'returned' => 0.0, 'current' => 0.0];

        $rows = Item::ordered()->get()
            ->map(fn (Item $item) => (object) (['item' => $item] + ($summary[$item->id] ?? $empty)))
            ->filter(fn ($r) => $r->item->is_active || abs($r->current) > 0.0001)
            ->values();

        return view('stock.warehouse', ['rows' => $rows]);
    }

    /** Pick a team (or a typed "Other" name) and see what it holds now. */
    public function teams(Request $request): View
    {
        $holders = $this->holders();
        $selected = $request->query('holder');
        $selected = $holders->has((string) $selected) ? (string) $selected : null;

        $lines = collect();
        if ($selected !== null) {
            $items = Item::ordered()->get()->keyBy('id');
            $lines = $this->stock->allHoldings()
                ->where('holder', $selected)
                ->map(fn ($h) => (object) ['item' => $items[$h->item_id], 'qty' => $h->qty])
                ->sortBy(fn ($l) => [$l->item->sort_order, $l->item->id])
                ->values();
        }

        return view('stock.teams', [
            'holders' => $holders,
            'selected' => $selected,
            'lines' => $lines,
        ]);
    }

    /** Items down, teams across. Wide on phones: scrolls sideways with the item name kept in view. */
    public function matrix(): View
    {
        $holdings = $this->stock->allHoldings();
        $holders = $this->holders()->filter(fn ($h) => $holdings->contains('holder', $h->key));
        $itemIds = $holdings->pluck('item_id')->unique();

        return view('stock.matrix', [
            'holders' => $holders,
            'items' => Item::ordered()->whereIn('id', $itemIds)->get(),
            'cell' => $holdings->mapWithKeys(fn ($h) => [$h->holder.'|'.$h->item_id => $h->qty]),
        ]);
    }

    /** Movement history of one item: date, reference, type, team or source, quantity, approved by. */
    public function item(Item $item): View
    {
        $current = $this->stock->warehouseSummary()[$item->id]['current'] ?? 0.0;

        return view('stock.item', [
            'item' => $item,
            'current' => $current,
            'movements' => $this->stock->itemMovements($item->id)->simplePaginate(30),
        ]);
    }

    /**
     * Everyone who can hold stock: active normal teams, any team that still holds something,
     * and each typed "Other" name with a holding. Keyed by holder key.
     *
     * @return Collection<string, object{key: string, label: string, inactive: bool}>
     */
    private function holders(): Collection
    {
        $holdings = $this->stock->allHoldings();
        $withStock = $holdings->pluck('team_id')->unique()->all();

        $teams = Team::ordered()->where('is_other', false)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $withStock))
            ->get()
            ->map(fn (Team $t) => (object) ['key' => (string) $t->id, 'label' => $t->name, 'inactive' => ! $t->is_active]);

        $others = $holdings->whereNotNull('other_team_name')->unique('holder')
            ->sortBy(fn ($h) => mb_strtolower($h->other_team_name))
            ->map(fn ($h) => (object) ['key' => $h->holder, 'label' => __('settings.other_team').': '.$h->other_team_name, 'inactive' => false]);

        return $teams->concat($others)->keyBy('key');
    }
}
