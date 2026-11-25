<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Services\StockService;
use Tests\TestCase;

/**
 * Stock (spec section 7):
 *   Warehouse stock = Imported − Exported + Returned
 *   Team holding    = Exported to team − Returned by team
 * Only APPROVED transactions count; draft, pending and rejected never change stock.
 */
class StockTest extends TestCase
{
    private function item(string $name): Item
    {
        return Item::where('name', $name)->firstOrFail();
    }

    private function team(string $name): Team
    {
        return Team::where('name', $name)->firstOrFail();
    }

    private function other(): Team
    {
        return Team::where('is_other', true)->firstOrFail();
    }

    /** A transaction in any status (for "does not count" checks). */
    private function inStatus(TransactionStatus $status, TransactionType $type, array $lines, ?Team $team = null): Transaction
    {
        $tx = $this->approved($type, $lines, $team);
        $tx->update(['status' => $status]);

        return $tx;
    }

    private function scenario(): void
    {
        $kamaran = $this->team('Kamaran');
        $this->approved(TransactionType::Import, ['CT 200/5' => 100, 'Cable 1x95' => 150.5]);
        $this->approved(TransactionType::Export, ['CT 200/5' => 30, 'Cable 1x95' => 25.25], $kamaran);
        $this->approved(TransactionType::Return, ['CT 200/5' => 5], $kamaran);
        $this->approved(TransactionType::Export, ['CT 200/5' => 4], $this->other(), 'Karwan');
        $this->approved(TransactionType::Return, ['CT 200/5' => 1], $this->other(), 'karwan');   // same team, other spelling
        $this->approved(TransactionType::Export, ['CT 200/5' => 2], $this->other(), 'Bakhtiar');

        // These must never count:
        $this->inStatus(TransactionStatus::Pending, TransactionType::Export, ['CT 200/5' => 10], $kamaran);
        $this->inStatus(TransactionStatus::Rejected, TransactionType::Export, ['CT 200/5' => 7], $kamaran);
        $this->inStatus(TransactionStatus::Draft, TransactionType::Import, ['CT 200/5' => 1000]);
    }

    // ------------------------------------------------------------ formulas

    public function test_warehouse_formula_uses_approved_transactions_only(): void
    {
        $this->scenario();
        $s = app(StockService::class)->warehouseSummary();
        $ct = $this->item('CT 200/5')->id;
        $cable = $this->item('Cable 1x95')->id;

        // CT: imported 100; exported 30 + 4 + 2 = 36; returned 5 + 1 = 6; current 100 − 36 + 6 = 70
        $this->assertSame(['imported' => 100.0, 'exported' => 36.0, 'returned' => 6.0, 'current' => 70.0], $s[$ct]);
        // Cable (metres): 150.5 − 25.25 = 125.25
        $this->assertSame(125.25, $s[$cable]['current']);
        $this->assertSame(70.0, app(StockService::class)->warehouse()[$ct]);
    }

    public function test_team_holding_formula_and_other_grouped_by_typed_name(): void
    {
        $this->scenario();
        $stock = app(StockService::class);
        $ct = $this->item('CT 200/5')->id;

        $this->assertSame(25.0, $stock->team($this->team('Kamaran')->id)[$ct]);    // 30 − 5 (pending/rejected ignored)
        $this->assertArrayNotHasKey($ct, $stock->team($this->team('Shwan')->id)->all());
        $this->assertSame(3.0, $stock->team($this->other()->id, 'KARWAN ')[$ct]);   // 4 − 1, case and spaces ignored
        $this->assertSame(2.0, $stock->team($this->other()->id, 'Bakhtiar')[$ct]);

        $holders = $stock->allHoldings()->where('item_id', $ct)->pluck('qty', 'holder');
        $this->assertSame(25.0, $holders[(string) $this->team('Kamaran')->id]);
        $this->assertCount(3, $holders);   // Kamaran, Other: Karwan, Other: Bakhtiar
    }

    // ------------------------------------------------------------ screens

    public function test_warehouse_screen_shows_totals_and_greys_out_zero_items(): void
    {
        $this->scenario();
        $ct = $this->item('CT 200/5');
        $screw = $this->item('Screw 19');

        $this->actingAs($this->controller())->get(route('stock.index'))->assertOk()
            ->assertSee('data-testid="current-'.$ct->id.'">70</span>', false)
            ->assertSee('data-testid="current-'.$this->item('Cable 1x95')->id.'">125.25</span>', false)
            ->assertSee('data-testid="current-'.$screw->id.'">0</span>', false)
            ->assertSee('class="card block p-3 hover:border-teal-600 bg-slate-50 text-slate-400"', false);   // grey row
    }

    public function test_inactive_items_show_only_when_they_still_have_stock(): void
    {
        $this->approved(TransactionType::Import, ['MCCB 400A' => 3]);
        $this->item('MCCB 400A')->update(['is_active' => false]);
        $this->item('Screw 19')->update(['is_active' => false]);

        $this->actingAs($this->auditor())->get(route('stock.index'))
            ->assertSee('MCCB 400A')
            ->assertDontSee('Screw 19');
    }

    public function test_team_holdings_screen(): void
    {
        $this->scenario();
        $kamaran = $this->team('Kamaran');
        $ct = $this->item('CT 200/5');
        $this->actingAs($this->manager());

        $this->get(route('stock.teams'))->assertOk()
            ->assertSee('Kamaran')->assertSee(__('settings.other_team').': Karwan')->assertSee(__('settings.other_team').': Bakhtiar');

        $this->get(route('stock.teams', ['holder' => $kamaran->id]))
            ->assertSee('data-testid="holds-'.$ct->id.'">25 pcs</span>', false)
            ->assertSee('25.25 m')->assertDontSee('125.25 m');

        // "Karwan" and "karwan" are one group; the database may label it with either spelling.
        $karwanKey = app(StockService::class)->allHoldings()
            ->first(fn ($h) => mb_strtolower((string) $h->other_team_name) === 'karwan')->holder;
        $this->get(route('stock.teams', ['holder' => $karwanKey]))
            ->assertSee('data-testid="holds-'.$ct->id.'">3 pcs</span>', false);

        $this->get(route('stock.teams', ['holder' => $this->team('Shwan')->id]))->assertSee(__('stock.holds_nothing'));
        $this->get(route('stock.teams', ['holder' => 'nonsense']))->assertOk()->assertDontSee(__('stock.holds_nothing'));
    }

    public function test_matrix_shows_items_down_and_teams_across(): void
    {
        $this->scenario();
        $kamaran = $this->team('Kamaran');
        $ct = $this->item('CT 200/5');

        $this->actingAs($this->controller())->get(route('stock.matrix'))->assertOk()
            ->assertSee('data-testid="cell-'.$kamaran->id.'-'.$ct->id.'">', false)
            ->assertSeeInOrder(['data-testid="cell-'.$kamaran->id.'-'.$ct->id.'"', '25'], false)
            ->assertSeeInOrder(['data-testid="cell-other:Bakhtiar-'.$ct->id.'"', '2'], false)
            ->assertDontSee('>Shwan<', false)              // teams without holdings are left out
            ->assertDontSee('Screw 19');                    // items nobody holds are left out
    }

    public function test_matrix_with_no_holdings_says_so(): void
    {
        $this->actingAs($this->controller())->get(route('stock.matrix'))->assertSee(__('stock.no_holdings'));
    }

    public function test_item_history_lists_approved_movements_newest_first(): void
    {
        $manager = $this->manager(['name' => 'Boss Manager']);
        $ct = $this->item('CT 200/5');
        $old = $this->approved(TransactionType::Import, ['CT 200/5' => 50]);
        $old->update(['transaction_date' => now()->subDays(5)->toDateString(), 'reviewed_by' => $manager->id]);
        $new = $this->approved(TransactionType::Export, ['CT 200/5' => 8], $this->team('Kamaran'));
        $new->update(['reviewed_by' => $manager->id]);
        $pending = $this->inStatus(TransactionStatus::Pending, TransactionType::Export, ['CT 200/5' => 3], $this->team('Shwan'));

        $this->actingAs($this->controller())->get(route('stock.item', $ct))->assertOk()
            ->assertSee('42 pcs')                                     // current
            ->assertSeeInOrder([$new->reference, $old->reference])     // newest first
            ->assertSee('−8 pcs')->assertSee('+50 pcs')
            ->assertSee('Kamaran')->assertSee('Supplier')->assertSee('Boss Manager')
            ->assertDontSee($pending->reference);
    }

    public function test_every_role_can_see_stock_and_guests_cannot(): void
    {
        $item = $this->item('CT 200/5');
        foreach ([$this->manager(), $this->controller(), $this->auditor()] as $user) {
            foreach ([route('stock.index'), route('stock.teams'), route('stock.matrix'), route('stock.item', $item)] as $url) {
                $this->actingAs($user)->get($url)->assertOk();
            }
        }
        auth()->logout();
        $this->get(route('stock.index'))->assertRedirect(route('login'));
    }

    public function test_home_shows_todays_movements(): void
    {
        $user = $this->controller();
        $today = $this->approved(TransactionType::Import, ['CT 200/5' => 1], by: $user);
        $yesterday = $this->approved(TransactionType::Import, ['CT 200/5' => 1], by: $user);
        $yesterday->update(['transaction_date' => now('Asia/Baghdad')->subDay()->toDateString()]);

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee(__('home.today'))
            ->assertSee($today->reference)
            ->assertDontSee($yesterday->reference);

        $this->actingAs($this->controller())->get('/')->assertSee(__('home.nothing_today'));   // other controller: not theirs
    }
}
