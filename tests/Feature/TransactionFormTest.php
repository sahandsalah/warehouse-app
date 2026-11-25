<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Livewire\TransactionForm;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** The transaction form: every conditional field (spec section 5), drafts and submit (section 6). */
class TransactionFormTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = $this->controller();
        $this->actingAs($this->user);
    }

    private function item(string $name): Item
    {
        return Item::where('name', $name)->firstOrFail();
    }

    private function team(string $name): Team
    {
        return Team::where('name', $name)->firstOrFail();
    }

    /** A form already filled with valid values for the given type. */
    private function form(string $type = 'import', array $qty = ['CT 200/5' => '3']): Testable
    {
        $quantities = [];
        foreach ($qty as $name => $q) {
            $quantities[$this->item($name)->id] = $q;
        }

        $t = Livewire::test(TransactionForm::class)
            ->set('type', $type)
            ->set('photo', UploadedFile::fake()->image('receipt.jpg', 800, 1000))
            ->set('quantities', $quantities);

        return match ($type) {
            'import' => $t->set('imported_from', 'Al-Noor Supplies'),
            default => $t->set('team_id', (string) $this->team('Kamaran')->id),
        };
    }

    // ------------------------------------------------------------ conditional fields

    public function test_date_defaults_to_today_in_baghdad(): void
    {
        Livewire::test(TransactionForm::class)
            ->assertSet('transaction_date', now('Asia/Baghdad')->toDateString());
    }

    public function test_changing_type_clears_fields_that_no_longer_apply(): void
    {
        $kamaran = (string) $this->team('Kamaran')->id;

        Livewire::test(TransactionForm::class)
            ->set('type', 'export')->set('team_id', $kamaran)
            ->set('type', 'import')
            ->assertSet('team_id', null)
            ->set('imported_from', 'Somebody')
            ->set('type', 'return')
            ->assertSet('imported_from', '')
            ->assertDontSee(__('transactions.imported_from_hint'));
    }

    public function test_hidden_fields_are_never_saved_even_if_sent(): void
    {
        $t = $this->form('import');
        $t->set('team_id', (string) $this->team('Shwan')->id)   // tampered value for a hidden field
            ->call('saveDraft')->assertHasNoErrors();

        $tx = Transaction::firstOrFail();
        $this->assertNull($tx->team_id);
        $this->assertSame('Al-Noor Supplies', $tx->imported_from);
    }

    public function test_team_is_required_for_export_and_return(): void
    {
        foreach (['export', 'return'] as $type) {
            $this->form($type)->set('team_id', null)->call('saveDraft')->assertHasErrors('team_id');
        }
    }

    public function test_imported_from_is_required_for_import(): void
    {
        $this->form('import')->set('imported_from', '  ')->call('saveDraft')->assertHasErrors('imported_from');
    }

    public function test_other_team_requires_a_typed_name_and_is_cleared_when_team_changes(): void
    {
        $other = (string) Team::where('is_other', true)->value('id');

        $t = $this->form('export')->set('team_id', $other)
            ->assertSee(__('transactions.fields.other_team_name'))
            ->call('saveDraft')->assertHasErrors('other_team_name');

        $t->set('other_team_name', 'Karwan')
            ->set('team_id', (string) $this->team('Shwan')->id)
            ->assertSet('other_team_name', '')
            ->assertDontSee(__('transactions.fields.other_team_name'));
    }

    public function test_other_team_name_is_saved_trimmed(): void
    {
        $other = (string) Team::where('is_other', true)->value('id');
        $this->form('export')->set('team_id', $other)->set('other_team_name', '  Karwan   Team ')
            ->call('saveDraft')->assertHasNoErrors();

        $this->assertSame('Karwan Team', Transaction::firstOrFail()->other_team_name);
    }

    public function test_date_cannot_be_in_the_future(): void
    {
        $tomorrow = now('Asia/Baghdad')->addDay()->toDateString();
        $this->form()->set('transaction_date', $tomorrow)->call('saveDraft')->assertHasErrors('transaction_date');
        $this->form()->set('transaction_date', 'not-a-date')->call('saveDraft')->assertHasErrors('transaction_date');
    }

    public function test_photo_is_required(): void
    {
        $this->form()->set('photo', null)->call('saveDraft')->assertHasErrors('photo');
    }

    public function test_photo_must_be_an_image_of_max_5_mb(): void
    {
        // A bad file is refused at upload time and never becomes the receipt photo.
        foreach ([
            UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->image('big.jpg')->size(6000),
        ] as $bad) {
            $this->form()->set('photo', null)
                ->set('photo', $bad)->assertHasErrors('photo')
                ->call('saveDraft')->assertHasErrors('photo');
        }
        $this->assertSame(0, Transaction::count());
    }

    // ------------------------------------------------------------ quantities

    public function test_at_least_one_item_with_quantity_above_zero(): void
    {
        $this->form('import', ['CT 200/5' => '0', 'Cable tie' => ''])->call('saveDraft')->assertHasErrors('quantities');
    }

    public function test_pieces_must_be_whole_numbers_and_metres_allow_two_decimals(): void
    {
        $ct = $this->item('CT 200/5')->id;
        $cable = $this->item('Cable 1x95')->id;

        $this->form('import', ['CT 200/5' => '2.5'])->call('saveDraft')->assertHasErrors("quantities.$ct");
        $this->form('import', ['Cable 1x95' => '12.555'])->call('saveDraft')->assertHasErrors("quantities.$cable");
        $this->form('import', ['CT 200/5' => '-4'])->call('saveDraft')->assertHasErrors("quantities.$ct");
        $this->form('import', ['CT 200/5' => 'abc'])->call('saveDraft')->assertHasErrors("quantities.$ct");
        $this->form('import', ['CT 200/5' => '100001'])->call('saveDraft')->assertHasErrors("quantities.$ct");

        $this->form('import', ['Cable 1x95' => '12.5', 'CT 200/5' => '100000'])->call('saveDraft')->assertHasNoErrors();
        $tx = Transaction::with('lines')->latest('id')->firstOrFail();
        $this->assertEquals(12.5, (float) $tx->lines->firstWhere('item_id', $cable)->quantity);
    }

    public function test_eastern_arabic_digits_are_read_as_western(): void
    {
        $cable = $this->item('Cable 1x95')->id;
        $this->form('import', ['Cable 1x95' => '١٢٫٥'])->call('saveDraft')->assertHasNoErrors();

        $this->assertEquals(12.5, (float) Transaction::firstOrFail()->lines()->where('item_id', $cable)->value('quantity'));
    }

    public function test_only_rows_with_quantity_are_saved(): void
    {
        $this->form('import', ['CT 200/5' => '3', 'Cable tie' => '0', 'Screw 17' => '', 'Steel band' => '7'])
            ->call('saveDraft')->assertHasNoErrors();

        $this->assertSame(2, Transaction::firstOrFail()->lines()->count());
    }

    public function test_inactive_item_or_team_cannot_be_used_in_a_new_transaction(): void
    {
        $item = $this->item('Screw 19');
        $item->update(['is_active' => false]);
        $this->form('import', ['Screw 19' => '5'])->call('saveDraft')->assertHasErrors("quantities.{$item->id}");

        $team = $this->team('Jihad');
        $team->update(['is_active' => false]);
        $this->form('export')->set('team_id', (string) $team->id)->call('saveDraft')->assertHasErrors('team_id');
    }

    // ------------------------------------------------------------ drafts and submit

    public function test_save_draft_stores_a_draft_without_reference(): void
    {
        $this->form()->call('saveDraft')->assertHasNoErrors()->assertRedirect();

        $tx = Transaction::firstOrFail();
        $this->assertSame(TransactionStatus::Draft, $tx->status);
        $this->assertNull($tx->reference);
        $this->assertSame($this->user->id, $tx->created_by);
        $this->assertDatabaseHas('transaction_status_history', ['transaction_id' => $tx->id, 'from_status' => null, 'to_status' => 'draft']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'model' => 'Transaction', 'model_id' => $tx->id]);
    }

    public function test_receipt_photo_is_compressed_to_1600px_jpeg_on_the_private_disk(): void
    {
        $this->form()->set('photo', UploadedFile::fake()->image('huge.png', 4000, 3000))->call('saveDraft')->assertHasNoErrors();

        $path = Transaction::firstOrFail()->receipt_image_path;
        $this->assertStringStartsWith('receipts/', $path);
        $this->assertStringEndsWith('.jpg', $path);
        Storage::disk('local')->assertExists($path);

        [$width, $height, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame(1600, $width);
        $this->assertSame(1200, $height);
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_submit_shows_a_summary_then_confirm_sends_it_with_a_reference(): void
    {
        $t = $this->form('import', ['CT 200/5' => '3', 'Cable 1x95' => '12.5'])
            ->call('review')->assertHasNoErrors()
            ->assertSet('step', 'summary')
            ->assertSee(__('transactions.summary_title'))
            ->assertSee('Al-Noor Supplies')
            ->assertSee('2 items, 15.5 units');

        $this->assertSame(0, Transaction::count());   // nothing saved until Confirm

        $t->call('back')->assertSet('step', 'form');
        $t->call('review')->call('confirm')->assertRedirect();

        $tx = Transaction::firstOrFail();
        $year = now('Asia/Baghdad')->year;
        $this->assertSame(TransactionStatus::Pending, $tx->status);
        $this->assertSame("WH-{$year}-000001", $tx->reference);
        $this->assertNotNull($tx->submitted_at);
        $this->assertDatabaseHas('transaction_status_history', ['transaction_id' => $tx->id, 'to_status' => 'pending']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'submitted', 'model_id' => $tx->id]);

        $this->form()->call('review')->call('confirm');
        $this->assertSame("WH-{$year}-000002", Transaction::latest('id')->value('reference'));
    }

    public function test_draft_gets_its_reference_only_when_submitted(): void
    {
        $this->form()->call('saveDraft');
        $draft = Transaction::firstOrFail();
        $this->assertNull($draft->reference);

        Livewire::test(TransactionForm::class, ['transaction' => $draft])
            ->assertSet('type', 'import')
            ->assertSet('imported_from', 'Al-Noor Supplies')
            ->call('review')->assertHasNoErrors()   // existing photo is kept, no new photo needed
            ->call('confirm');

        $draft->refresh();
        $this->assertSame(TransactionStatus::Pending, $draft->status);
        $this->assertMatchesRegularExpression('/^WH-\d{4}-000001$/', $draft->reference);
        $this->assertDatabaseHas('transaction_status_history', ['transaction_id' => $draft->id, 'from_status' => 'draft', 'to_status' => 'pending']);
    }

    public function test_resubmitting_a_rejected_transaction_keeps_its_reference(): void
    {
        $this->form()->call('review')->call('confirm');
        $tx = Transaction::firstOrFail();
        $tx->update(['status' => TransactionStatus::Rejected]);   // Phase 3 will do this through Reject
        $ref = $tx->reference;

        Livewire::test(TransactionForm::class, ['transaction' => $tx->fresh()])
            ->set('imported_from', 'Corrected supplier')
            ->call('review')->call('confirm')->assertHasNoErrors();

        $tx->refresh();
        $this->assertSame($ref, $tx->reference);
        $this->assertSame(TransactionStatus::Pending, $tx->status);
        $this->assertSame('Corrected supplier', $tx->imported_from);
    }

    public function test_retake_replaces_the_old_photo_file(): void
    {
        $this->form()->call('saveDraft');
        $tx = Transaction::firstOrFail();
        $old = $tx->receipt_image_path;

        Livewire::test(TransactionForm::class, ['transaction' => $tx])
            ->set('photo', UploadedFile::fake()->image('new.jpg', 600, 800))
            ->call('saveDraft')->assertHasNoErrors();

        $new = $tx->fresh()->receipt_image_path;
        // The photo address changes too, so no phone keeps showing a cached old photo.
        $this->assertNotSame($tx->receiptUrl(), $tx->fresh()->receiptUrl());
        $this->assertNotSame($old, $new);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($new);
    }

    // ------------------------------------------------------------ stock checks at submit

    public function test_export_shows_warehouse_stock_and_blocks_more_than_available(): void
    {
        $this->approved(TransactionType::Import, ['CT 200/5' => 10]);
        $ct = $this->item('CT 200/5')->id;

        $t = $this->form('export', ['CT 200/5' => '11']);
        $this->assertEquals(10, $t->get('available')[$ct]);

        $t->call('review')->assertHasErrors("quantities.$ct")->assertSet('step', 'form');

        // A draft may still be saved (stock is only checked at Submit).
        $t->call('saveDraft')->assertHasNoErrors();

        $this->form('export', ['CT 200/5' => '10'])->call('review')->assertHasNoErrors()->call('confirm');
        $this->assertSame(1, Transaction::where('status', 'pending')->count());
    }

    public function test_only_approved_transactions_count_as_stock(): void
    {
        $this->approved(TransactionType::Import, ['CT 200/5' => 10]);
        // A pending import of 50 does not add stock yet.
        $this->form('import', ['CT 200/5' => '50'])->call('review')->call('confirm');

        $ct = $this->item('CT 200/5')->id;
        $this->form('export', ['CT 200/5' => '11'])->call('review')->assertHasErrors("quantities.$ct");
    }

    public function test_return_is_limited_to_what_the_team_holds(): void
    {
        $this->approved(TransactionType::Import, ['MCCB 100A' => 20]);
        $this->approved(TransactionType::Export, ['MCCB 100A' => 5], $this->team('Kamaran'));
        $mccb = $this->item('MCCB 100A')->id;

        $t = $this->form('return', ['MCCB 100A' => '6']);
        $this->assertEquals(5, $t->get('available')[$mccb]);
        $t->call('review')->assertHasErrors("quantities.$mccb");

        $this->form('return', ['MCCB 100A' => '5'])->call('review')->assertHasNoErrors();

        $this->form('return', ['MCCB 100A' => '1'])->set('team_id', (string) $this->team('Shwan')->id)
            ->call('review')->assertHasErrors("quantities.$mccb");
    }

    public function test_other_team_holdings_are_grouped_by_typed_name(): void
    {
        $other = Team::where('is_other', true)->firstOrFail();
        $this->approved(TransactionType::Import, ['Cable 1x95' => 100]);
        $this->approved(TransactionType::Export, ['Cable 1x95' => 40.5], $other, 'Karwan');
        $cable = $this->item('Cable 1x95')->id;

        $this->form('return', ['Cable 1x95' => '40.5'])->set('team_id', (string) $other->id)
            ->set('other_team_name', '  karwan ')
            ->call('review')->assertHasNoErrors();

        $this->form('return', ['Cable 1x95' => '1'])->set('team_id', (string) $other->id)
            ->set('other_team_name', 'Bakhtiar')
            ->call('review')->assertHasErrors("quantities.$cable");
    }

    public function test_import_has_no_stock_limit(): void
    {
        $t = $this->form('import', ['CT 200/5' => '500']);
        $this->assertNull($t->get('available'));
        $t->call('review')->assertHasNoErrors();
    }

    // ------------------------------------------------------------ who may use the form

    public function test_manager_and_auditor_cannot_use_the_form(): void
    {
        foreach ([$this->manager(), $this->auditor()] as $user) {
            $this->actingAs($user)->get(route('transactions.create'))->assertForbidden();
            Livewire::actingAs($user)->test(TransactionForm::class)->assertForbidden();
        }
        $this->assertSame(0, Transaction::count());
    }

    public function test_pending_transaction_is_locked(): void
    {
        $this->form()->call('review')->call('confirm');
        $tx = Transaction::firstOrFail();

        $this->get(route('transactions.edit', $tx))->assertForbidden();
        Livewire::test(TransactionForm::class, ['transaction' => $tx])->assertForbidden();
        $this->delete(route('transactions.destroy', $tx))->assertForbidden();
        $this->assertModelExists($tx);
    }

    public function test_double_confirm_cannot_submit_twice(): void
    {
        $this->form()->call('saveDraft');
        $tx = Transaction::firstOrFail();

        $first = Livewire::test(TransactionForm::class, ['transaction' => $tx])->call('review');
        $second = Livewire::test(TransactionForm::class, ['transaction' => $tx])->call('review');
        $first->call('confirm');
        $second->call('confirm')->assertForbidden();   // already pending → no longer editable

        $this->assertSame(1, AuditLog::where('action', 'submitted')->count());
    }
}
