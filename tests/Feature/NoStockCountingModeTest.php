<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Livewire\TransactionForm;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Reports\ReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner's mode of 2026-11-26 for entering old handwritten receipts:
 *   STOCK_LIMITS=false  → no opening stock needed, exports/returns never blocked, warehouse stock screens hidden
 *   COUNT_PENDING=true  → submitted transactions count in holdings and reports right away
 * The receipt photo stays required.
 */
class NoStockCountingModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['warehouse.stock_limits' => false, 'warehouse.count_pending' => true]);
    }

    private function id(string $item): int
    {
        return Item::where('name', $item)->value('id');
    }

    private function team(string $name): Team
    {
        return Team::where('name', $name)->firstOrFail();
    }

    private function enter(string $type, string $team, array $qty, string $date)
    {
        $quantities = [];
        foreach ($qty as $name => $q) {
            $quantities[$this->id($name)] = $q;
        }

        return Livewire::test(TransactionForm::class)
            ->set('type', $type)
            ->set('team_id', (string) $this->team($team)->id)
            ->set('transaction_date', $date)
            ->set('photo', UploadedFile::fake()->image('handwritten.jpg', 800, 1100))
            ->set('quantities', $quantities);
    }

    public function test_export_without_any_stock_is_accepted_and_shows_no_stock_numbers(): void
    {
        $this->actingAs($this->controller());

        $form = $this->enter('export', 'Kamaran', ['CT 200/5' => '25'], '2026-10-03');
        $this->assertNull($form->get('available'));                       // no "in stock" numbers, no red warning
        $form->call('review')->assertHasNoErrors()->call('confirm');

        $this->assertSame(TransactionStatus::Pending, Transaction::firstOrFail()->status);
    }

    public function test_return_without_a_recorded_export_is_accepted(): void
    {
        $this->actingAs($this->controller());

        $this->enter('return', 'Shwan', ['Cable 1x95' => '12.5'], '2026-10-05')
            ->call('review')->assertHasNoErrors()->call('confirm');

        $this->assertSame(1, Transaction::count());
    }

    public function test_photo_is_still_required(): void
    {
        $this->actingAs($this->controller());

        $this->enter('export', 'Kamaran', ['CT 200/5' => '1'], '2026-10-03')
            ->set('photo', null)
            ->call('review')->assertHasErrors('photo');
    }

    public function test_approval_does_not_block_on_stock(): void
    {
        $tx = $this->approved(TransactionType::Export, ['CT 200/5' => 40], $this->team('Kamaran'));
        $tx->update(['status' => TransactionStatus::Pending]);

        $this->actingAs($this->manager())->post(route('approvals.approve', $tx))->assertSessionHasNoErrors();
        $this->assertSame(TransactionStatus::Approved, $tx->fresh()->status);
    }

    public function test_pending_counts_right_away_in_the_movements_by_team_report(): void
    {
        $k = $this->team('Kamaran');
        $pending = $this->approved(TransactionType::Export, ['CT 200/5' => 30], $k);
        $pending->update(['status' => TransactionStatus::Pending, 'transaction_date' => '2026-10-02']);
        $approved = $this->approved(TransactionType::Return, ['CT 200/5' => 4], $k);
        $approved->update(['transaction_date' => '2026-10-20']);
        $rejected = $this->approved(TransactionType::Export, ['CT 200/5' => 99], $k);
        $rejected->update(['status' => TransactionStatus::Rejected, 'transaction_date' => '2026-10-10']);
        $draft = $this->approved(TransactionType::Export, ['CT 200/5' => 77], $k);
        $draft->update(['status' => TransactionStatus::Draft, 'transaction_date' => '2026-10-11']);

        $r = app(ReportService::class)->build('team_movements', '2026-10-01', '2026-10-31');

        // Rejected and draft never count; pending + approved do.
        $this->assertSame([[
            'team' => 'Kamaran', 'item' => 'CT 200/5', 'unit' => 'pcs',
            'exported' => 30.0, 'returned' => 4.0, 'net' => 26.0,
        ]], $r->rows);
    }

    public function test_warehouse_stock_screens_and_report_are_hidden(): void
    {
        $this->actingAs($this->auditor());

        $this->get(route('stock.index'))->assertRedirect(route('stock.teams'));
        $this->get(route('stock.teams'))->assertOk()
            ->assertDontSee('href="'.route('stock.index').'"', false)          // no Warehouse tab
            ->assertSee(__('stock.counts_pending'));
        $this->get('/')->assertSee('href="'.route('stock.teams').'"', false);   // Stock tab opens on team holdings

        $this->get(route('reports.index'))->assertOk()
            ->assertDontSee(__('reports.stock_on_date'))
            ->assertSee(__('reports.team_movements'));
        $this->get(route('reports.show', 'stock_on_date'))->assertNotFound();

        $this->get(route('stock.item', Item::first()))->assertOk()->assertDontSee(__('stock.current'));
    }

    public function test_switching_back_restores_the_spec_rules(): void
    {
        config(['warehouse.stock_limits' => true, 'warehouse.count_pending' => false]);
        $this->actingAs($this->controller());

        $this->enter('export', 'Kamaran', ['CT 200/5' => '25'], '2026-10-03')
            ->call('review')->assertHasErrors('quantities.'.$this->id('CT 200/5'));
        $this->get(route('stock.index'))->assertOk();
    }
}
