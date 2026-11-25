<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Item;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ReceiptImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Who can see, edit, delete and open the receipt of which transaction (spec sections 4 and 10).
 * Controller: own + approved. Manager/Auditor: everything except drafts. Only the creator edits/deletes Draft/Rejected.
 */
class TransactionAccessTest extends TestCase
{
    private User $owner;

    private User $otherController;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = $this->controller();
        $this->otherController = $this->controller();
    }

    private function tx(TransactionStatus $status): Transaction
    {
        $path = app(ReceiptImageService::class)->store(UploadedFile::fake()->image('r.jpg', 400, 600));

        return Transaction::create([
            'reference' => $status === TransactionStatus::Draft ? null : 'WH-2026-'.random_int(100000, 999999),
            'type' => TransactionType::Import,
            'imported_from' => 'Supplier',
            'transaction_date' => now()->toDateString(),
            'receipt_image_path' => $path,
            'status' => $status,
            'created_by' => $this->owner->id,
        ]);
    }

    public function test_view_rules_for_detail_page_and_receipt_photo(): void
    {
        $manager = $this->manager();
        $auditor = $this->auditor();

        // [status, owner, other controller, manager, auditor]
        $cases = [
            [TransactionStatus::Draft, true, false, false, false],
            [TransactionStatus::Pending, true, false, true, true],
            [TransactionStatus::Approved, true, true, true, true],
            [TransactionStatus::Rejected, true, false, true, true],
        ];

        foreach ($cases as $case) {
            $status = array_shift($case);
            $allowed = $case;
            $tx = $this->tx($status);
            foreach ([$this->owner, $this->otherController, $manager, $auditor] as $i => $user) {
                $show = $this->actingAs($user)->get(route('transactions.show', $tx));
                $photo = $this->actingAs($user)->get(route('transactions.receipt', $tx));
                if ($allowed[$i]) {
                    $show->assertOk();
                    $photo->assertOk()->assertHeader('Content-Type', 'image/jpeg');
                } else {
                    $show->assertForbidden();
                    $photo->assertForbidden();
                }
            }
        }
    }

    public function test_guests_cannot_open_receipts(): void
    {
        $tx = $this->tx(TransactionStatus::Approved);
        auth()->logout();

        $this->get(route('transactions.receipt', $tx))->assertRedirect(route('login'));
    }

    public function test_only_the_creator_can_edit_or_delete_and_only_draft_or_rejected(): void
    {
        foreach (TransactionStatus::cases() as $status) {
            $tx = $this->tx($status);
            $editable = in_array($status, [TransactionStatus::Draft, TransactionStatus::Rejected], true);

            $this->actingAs($this->owner)->get(route('transactions.edit', $tx))->assertStatus($editable ? 200 : 403);
            $this->actingAs($this->otherController)->get(route('transactions.edit', $tx))->assertForbidden();
            $this->actingAs($this->manager())->get(route('transactions.edit', $tx))->assertForbidden();
            $this->actingAs($this->auditor())->delete(route('transactions.destroy', $tx))->assertForbidden();
            $this->actingAs($this->otherController)->delete(route('transactions.destroy', $tx))->assertForbidden();
        }
    }

    public function test_deleting_a_draft_removes_it_and_its_photo_and_is_audited(): void
    {
        $tx = $this->tx(TransactionStatus::Draft);
        $tx->lines()->create(['item_id' => Item::first()->id, 'quantity' => 2]);
        $path = $tx->receipt_image_path;

        $this->actingAs($this->owner)->delete(route('transactions.destroy', $tx))->assertRedirect(route('transactions.index'));

        $this->assertModelMissing($tx);
        $this->assertDatabaseMissing('transaction_lines', ['transaction_id' => $tx->id]);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deleted', 'model' => 'Transaction', 'model_id' => $tx->id]);
    }

    public function test_lists_show_the_right_transactions(): void
    {
        $draft = $this->tx(TransactionStatus::Draft);
        $pending = $this->tx(TransactionStatus::Pending);

        // Owner sees own draft and pending; filter by status works.
        $this->actingAs($this->owner)->get(route('transactions.index'))->assertOk()
            ->assertSee(__('transactions.draft_no_ref'))->assertSee($pending->reference);
        $this->actingAs($this->owner)->get(route('transactions.index', ['status' => 'pending']))
            ->assertSee($pending->reference)->assertDontSee(__('transactions.draft_no_ref'));

        // Another controller's list ("My transactions") shows none of them.
        $this->actingAs($this->otherController)->get(route('transactions.index'))
            ->assertDontSee($pending->reference)->assertSee(__('transactions.none'));

        // Manager sees pending but never drafts.
        $this->actingAs($this->manager())->get(route('transactions.index'))
            ->assertSee($pending->reference)->assertDontSee(__('transactions.draft_no_ref'));

        // Bad filter value is rejected.
        $this->actingAs($this->owner)->get(route('transactions.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
    }

    public function test_detail_page_shows_edit_buttons_only_when_allowed(): void
    {
        $draft = $this->tx(TransactionStatus::Draft);
        $pending = $this->tx(TransactionStatus::Pending);

        $this->actingAs($this->owner)->get(route('transactions.show', $draft))->assertSee(route('transactions.edit', $draft));
        $this->actingAs($this->owner)->get(route('transactions.show', $pending))->assertDontSee(route('transactions.edit', $pending));
    }
}
