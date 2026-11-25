<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Team;
use App\Models\Transaction;
use App\Reports\ReportService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** The 5 reports, their date ranges, Excel and PDF downloads, and who may use them (spec section 10). */
class ReportsTest extends TestCase
{
    private function team(string $name): Team
    {
        return Team::where('name', $name)->firstOrFail();
    }

    private function dated(Transaction $tx, string $date): Transaction
    {
        $tx->update(['transaction_date' => $date]);

        return $tx;
    }

    private function build(string $key, string $from, string $to)
    {
        return app(ReportService::class)->build($key, $from, $to);
    }

    public function test_register_lists_every_line_in_the_period_except_drafts(): void
    {
        $manager = $this->manager(['name' => 'Boss']);
        $a = $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 10, 'Cable 1x95' => 2.5]), '2026-03-10');
        $a->update(['reviewed_by' => $manager->id, 'reviewed_at' => now()]);
        $p = $this->dated($this->approved(TransactionType::Export, ['CT 200/5' => 3], $this->team('Kamaran')), '2026-03-12');
        $p->update(['status' => TransactionStatus::Pending]);
        $d = $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 99]), '2026-03-11');
        $d->update(['status' => TransactionStatus::Draft]);
        $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 1]), '2026-04-01');   // outside

        $r = $this->build('register', '2026-03-01', '2026-03-31');

        $this->assertCount(3, $r->rows);   // 2 lines of $a + 1 line of $p
        $this->assertSame([$a->reference, $a->reference, $p->reference], array_column($r->rows, 'reference'));
        $this->assertSame('Boss', $r->rows[0]['approved_by']);
        $this->assertSame('', $r->rows[2]['approved_by']);           // pending: not approved yet
        $this->assertSame('Kamaran', $r->rows[2]['party']);
        $this->assertSame(2.5, $r->rows[1]['qty']);
    }

    public function test_stock_on_a_date_uses_transaction_date(): void
    {
        $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 100]), '2026-01-05');
        $this->dated($this->approved(TransactionType::Export, ['CT 200/5' => 30], $this->team('Kamaran')), '2026-02-10');
        $this->dated($this->approved(TransactionType::Return, ['CT 200/5' => 5], $this->team('Kamaran')), '2026-03-01');

        $row = fn ($date) => collect($this->build('stock_on_date', '2026-01-01', $date)->rows)->firstWhere('item', 'CT 200/5');

        $this->assertSame(100.0, $row('2026-01-31')['current']);
        $this->assertSame(70.0, $row('2026-02-10')['current']);   // same day counts
        $this->assertSame(75.0, $row('2026-03-31')['current']);
        $this->assertSame(0.0, $row('2026-01-04')['current']);
    }

    public function test_team_holdings_on_a_date_with_matrix(): void
    {
        $other = Team::where('is_other', true)->first();
        $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 100]), '2026-01-01');
        $this->dated($this->approved(TransactionType::Export, ['CT 200/5' => 8], $this->team('Kamaran')), '2026-02-01');
        $this->dated($this->approved(TransactionType::Export, ['CT 200/5' => 3], $other, 'Karwan'), '2026-02-02');
        $this->dated($this->approved(TransactionType::Return, ['CT 200/5' => 8], $this->team('Kamaran')), '2026-03-01');

        $feb = $this->build('team_holdings', '2026-01-01', '2026-02-28');
        $this->assertSame([['team' => 'Kamaran', 'item' => 'CT 200/5', 'qty' => 8.0, 'unit' => 'pcs'],
            ['team' => __('settings.other_team').': Karwan', 'item' => 'CT 200/5', 'qty' => 3.0, 'unit' => 'pcs']], $feb->rows);
        $this->assertSame(['item' => 'CT 200/5', (string) $this->team('Kamaran')->id => 8.0, 'other:Karwan' => 3.0], $feb->matrix['rows'][0]);

        $mar = $this->build('team_holdings', '2026-01-01', '2026-03-31');
        $this->assertCount(1, $mar->rows);   // Kamaran returned everything
    }

    public function test_movements_by_team_in_a_period(): void
    {
        $k = $this->team('Kamaran');
        $this->dated($this->approved(TransactionType::Export, ['Cable 1x95' => 40.5], $k), '2026-05-02');
        $this->dated($this->approved(TransactionType::Export, ['Cable 1x95' => 10], $k), '2026-05-20');
        $this->dated($this->approved(TransactionType::Return, ['Cable 1x95' => 5.25], $k), '2026-05-25');
        $this->dated($this->approved(TransactionType::Export, ['Cable 1x95' => 999], $k), '2026-06-01');   // outside
        $pending = $this->dated($this->approved(TransactionType::Export, ['Cable 1x95' => 7], $k), '2026-05-03');
        $pending->update(['status' => TransactionStatus::Pending]);

        $r = $this->build('team_movements', '2026-05-01', '2026-05-31');

        $this->assertSame([['team' => 'Kamaran', 'item' => 'Cable 1x95', 'unit' => 'm', 'exported' => 50.5, 'returned' => 5.25, 'net' => 45.25]], $r->rows);
    }

    public function test_imports_by_source_group_typed_names(): void
    {
        $a = $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 10]), '2026-05-02');
        $a->update(['imported_from' => 'Al-Noor']);
        $b = $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 5]), '2026-05-03');
        $b->update(['imported_from' => ' al-noor ']);
        $c = $this->dated($this->approved(TransactionType::Import, ['MCCB 100A' => 2]), '2026-05-04');
        $c->update(['imported_from' => 'KESK']);

        $r = $this->build('imports', '2026-05-01', '2026-05-31');

        $this->assertCount(2, $r->rows);
        $alnoor = collect($r->rows)->first(fn ($row) => mb_strtolower($row['source']) === 'al-noor');
        $this->assertSame(15.0, $alnoor['qty']);
        $this->assertSame(2, $alnoor['receipts']);
    }

    // ------------------------------------------------------------ screens and downloads

    public function test_report_screens_for_manager_and_auditor_only(): void
    {
        foreach ([$this->manager(), $this->auditor()] as $user) {
            $this->actingAs($user)->get(route('reports.index'))->assertOk();
            foreach (ReportService::KEYS as $key) {
                $this->actingAs($user)->get(route('reports.show', $key))->assertOk()->assertSee(__('reports.'.$key));
            }
        }

        $controller = $this->controller();
        $this->actingAs($controller)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($controller)->get(route('reports.show', ['register', 'format' => 'xlsx']))->assertForbidden();

        $this->actingAs($this->manager())->get(route('reports.show', 'nonsense'))->assertNotFound();
        $this->get(route('reports.show', ['register', 'from' => '2026-05-10', 'to' => '2026-05-01']))->assertSessionHasErrors('to');
    }

    public function test_default_period_is_this_month(): void
    {
        $tz = 'Asia/Baghdad';
        $this->actingAs($this->auditor())->get(route('reports.show', 'register'))
            ->assertSee('value="'.now($tz)->startOfMonth()->toDateString().'"', false)
            ->assertSee('value="'.now($tz)->toDateString().'"', false);
    }

    public function test_excel_download_has_the_report_and_is_audited(): void
    {
        $this->dated($this->approved(TransactionType::Import, ['CT 200/5' => 10, 'Cable 1x95' => 2.5]), '2026-03-10');
        $user = $this->auditor();

        $response = $this->actingAs($user)->get(route('reports.show', ['register', 'from' => '2026-03-01', 'to' => '2026-03-31', 'format' => 'xlsx']));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getSheet(0);
        $this->assertSame(__('reports.register'), $sheet->getCell('A1')->getValue());
        $this->assertSame(__('reports.col.reference'), $sheet->getCell('A4')->getValue());
        $this->assertSame('CT 200/5', $sheet->getCell('E5')->getValue());
        $this->assertEquals(2.5, $sheet->getCell('F6')->getValue());   // numbers stay numbers
        $this->assertFalse($sheet->getRightToLeft());

        $this->assertDatabaseHas('audit_logs', ['action' => 'report_exported', 'user_id' => $user->id]);
    }

    public function test_kurdish_excel_is_right_to_left_and_team_holdings_has_a_matrix_sheet(): void
    {
        $this->approved(TransactionType::Import, ['CT 200/5' => 10]);
        $this->approved(TransactionType::Export, ['CT 200/5' => 4], $this->team('Kamaran'));

        $response = $this->actingAs($this->manager(['language' => 'ckb']))
            ->get(route('reports.show', ['team_holdings', 'format' => 'xlsx']));

        $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $this->assertSame(2, $book->getSheetCount());
        $this->assertTrue($book->getSheet(0)->getRightToLeft());
        $this->assertSame('کاڵای لای تیمەکان', $book->getSheet(0)->getCell('A1')->getValue());
    }

    public function test_pdf_download_in_both_languages(): void
    {
        $this->approved(TransactionType::Import, ['CT 200/5' => 10]);

        foreach (['en', 'ckb'] as $lang) {
            $response = $this->actingAs($this->manager(['language' => $lang]))
                ->get(route('reports.show', ['stock_on_date', 'format' => 'pdf']));
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $pdf = $response->getContent();
            $this->assertStringStartsWith('%PDF', $pdf);
            $this->assertStringContainsString('Vazirmatn', $pdf);   // the Kurdish-capable font is embedded
        }
    }
}
