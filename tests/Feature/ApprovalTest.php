<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Livewire\TransactionForm;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\TransactionStatusHistory;
use App\Models\User;
use App\Notifications\TransactionReviewed;
use App\Services\StockService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Approval workflow (spec section 6) and the stock re-check at approval (section 7). */
class ApprovalTest extends TestCase
{
    private User $manager;

    private User $controllerUser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->manager = $this->manager();
        $this->controllerUser = $this->controller();
    }

    /** A pending transaction from the Controller. $lines: item name => qty */
    private function pending(TransactionType $type, array $lines, ?Team $team = null, ?string $otherName = null, ?User $by = null, string $submittedAt = 'now'): Transaction
    {
        static $n = 0;
        $tx = Transaction::create([
            'reference' => 'WH-2026-'.str_pad((string) ++$n, 6, '0', STR_PAD_LEFT),
            'type' => $type,
            'team_id' => $team?->id,
            'other_team_name' => $otherName,
            'imported_from' => $type === TransactionType::Import ? 'Supplier' : null,
            'transaction_date' => now()->toDateString(),
            'receipt_image_path' => 'receipts/x.jpg',
            'status' => TransactionStatus::Pending,
            'created_by' => ($by ?? $this->controllerUser)->id,
            'submitted_at' => now()->modify($submittedAt),
        ]);
        foreach ($lines as $name => $qty) {
            $tx->lines()->create(['item_id' => Item::where('name', $name)->value('id'), 'quantity' => $qty]);
        }

        return $tx;
    }

    private function team(string $name): Team
    {
        return Team::where('name', $name)->firstOrFail();
    }

    private function warehouse(string $item): float
    {
        return (float) (app(StockService::class)->warehouse()[Item::where('name', $item)->value('id')] ?? 0);
    }

    // ------------------------------------------------------------ approve

    public function test_manager_approves_and_stock_changes(): void
    {
        Notification::fake();
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 10]);
        $this->assertSame(0.0, $this->warehouse('CT 200/5'));   // pending does not count

        $this->actingAs($this->manager)->post(route('approvals.approve', $tx))->assertRedirect();

        $tx->refresh();
        $this->assertSame(TransactionStatus::Approved, $tx->status);
        $this->assertSame($this->manager->id, $tx->reviewed_by);
        $this->assertNotNull($tx->reviewed_at);
        $this->assertSame(10.0, $this->warehouse('CT 200/5'));
        $this->assertDatabaseHas('transaction_status_history', ['transaction_id' => $tx->id, 'from_status' => 'pending', 'to_status' => 'approved', 'user_id' => $this->manager->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'approved', 'model_id' => $tx->id, 'user_id' => $this->manager->id]);
        Notification::assertSentTo($this->controllerUser, TransactionReviewed::class);
    }

    public function test_approval_is_blocked_when_stock_changed_since_submit(): void
    {
        $this->approved(TransactionType::Import, ['CT 200/5' => 10]);
        // Both were fine when submitted (10 in stock each time)...
        $first = $this->pending(TransactionType::Export, ['CT 200/5' => 6], $this->team('Kamaran'));
        $second = $this->pending(TransactionType::Export, ['CT 200/5' => 6], $this->team('Shwan'));

        $this->actingAs($this->manager)->post(route('approvals.approve', $first))->assertSessionHasNoErrors();

        // ...but after the first approval only 4 are left.
        $this->from(route('transactions.show', $second))
            ->post(route('approvals.approve', $second))
            ->assertRedirect(route('transactions.show', $second))
            ->assertSessionHasErrors('approve');

        $this->assertSame(TransactionStatus::Pending, $second->fresh()->status);
        $this->assertSame(4.0, $this->warehouse('CT 200/5'));   // never negative
        $errors = session('errors')->get('approve');
        $this->assertSame(__('approvals.stock_changed'), $errors[0]);
        $this->assertStringContainsString('CT 200/5', $errors[1]);
    }

    public function test_return_approval_rechecks_team_holding(): void
    {
        $kamaran = $this->team('Kamaran');
        $this->approved(TransactionType::Import, ['MCCB 100A' => 10]);
        $this->approved(TransactionType::Export, ['MCCB 100A' => 3], $kamaran);
        $r1 = $this->pending(TransactionType::Return, ['MCCB 100A' => 2], $kamaran);
        $r2 = $this->pending(TransactionType::Return, ['MCCB 100A' => 2], $kamaran);

        $this->actingAs($this->manager)->post(route('approvals.approve', $r1))->assertSessionHasNoErrors();
        $this->post(route('approvals.approve', $r2))->assertSessionHasErrors('approve');

        $this->assertEquals(1, app(StockService::class)->team($kamaran->id)[Item::where('name', 'MCCB 100A')->value('id')]);
    }

    public function test_manager_cannot_approve_or_reject_own_entry(): void
    {
        // e.g. a Controller who was later made Manager
        $own = $this->pending(TransactionType::Import, ['CT 200/5' => 1], by: $this->manager);

        $this->actingAs($this->manager)->post(route('approvals.approve', $own))->assertForbidden();
        $this->post(route('approvals.reject', $own), ['reason' => 'Some reason'])->assertForbidden();
        $this->assertSame(TransactionStatus::Pending, $own->fresh()->status);

        $this->get(route('transactions.show', $own))
            ->assertSee(__('approvals.own_entry'))
            ->assertDontSee(route('approvals.approve', $own));
    }

    public function test_only_pending_can_be_reviewed(): void
    {
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 1]);
        $this->actingAs($this->manager)->post(route('approvals.approve', $tx));

        // Approving or rejecting again does nothing.
        $this->post(route('approvals.approve', $tx))->assertSessionHasErrors('approve');
        $this->post(route('approvals.reject', $tx), ['reason' => 'Changed my mind'])->assertSessionHasErrors('approve');
        $this->assertSame(TransactionStatus::Approved, $tx->fresh()->status);
        $this->assertSame(1, $tx->history()->where('to_status', 'approved')->count());
    }

    public function test_controller_and_auditor_cannot_approve_or_reject(): void
    {
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 1]);

        foreach ([$this->controllerUser, $this->auditor()] as $user) {
            $this->actingAs($user)->post(route('approvals.approve', $tx))->assertForbidden();
            $this->actingAs($user)->post(route('approvals.reject', $tx), ['reason' => 'Not allowed'])->assertForbidden();
            $this->actingAs($user)->get(route('approvals.index'))->assertForbidden();
            $this->actingAs($user)->get(route('transactions.show', $tx))->assertDontSee(route('approvals.approve', $tx));
        }
        $this->assertSame(TransactionStatus::Pending, $tx->fresh()->status);
    }

    public function test_approved_transaction_is_locked_for_everyone(): void
    {
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 1]);
        $this->actingAs($this->manager)->post(route('approvals.approve', $tx));

        $this->actingAs($this->controllerUser)->get(route('transactions.edit', $tx))->assertForbidden();
        $this->delete(route('transactions.destroy', $tx))->assertForbidden();
        Livewire::test(TransactionForm::class, ['transaction' => $tx])->assertForbidden();
        $this->assertModelExists($tx);
    }

    // ------------------------------------------------------------ reject + resubmit

    public function test_reject_needs_a_reason_of_at_least_5_characters(): void
    {
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 1]);
        $this->actingAs($this->manager);

        $this->post(route('approvals.reject', $tx), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('approvals.reject', $tx), ['reason' => '  abcd  '])->assertSessionHasErrors('reason');
        $this->assertSame(TransactionStatus::Pending, $tx->fresh()->status);
    }

    public function test_reject_then_controller_fixes_and_resubmits_with_same_reference(): void
    {
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 1]);
        Storage::disk('local')->put('receipts/x.jpg', 'x');
        $ref = $tx->reference;

        $this->actingAs($this->manager)->post(route('approvals.reject', $tx), ['reason' => 'Photo is blurry, take it again'])
            ->assertSessionHasNoErrors();

        $tx->refresh();
        $this->assertSame(TransactionStatus::Rejected, $tx->status);
        $this->assertSame('Photo is blurry, take it again', $tx->rejection_reason);
        $this->assertDatabaseHas('transaction_status_history', ['transaction_id' => $tx->id, 'to_status' => 'rejected', 'comment' => 'Photo is blurry, take it again']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'rejected', 'model_id' => $tx->id]);

        // Controller sees the reason on the detail page, the form, and in notifications.
        $this->actingAs($this->controllerUser)->get(route('transactions.show', $tx))->assertSee('Photo is blurry, take it again');
        $this->get(route('transactions.edit', $tx))->assertOk()->assertSee('Photo is blurry, take it again');
        $this->get('/')->assertSee('data-testid="unread-count"', false);
        $this->get(route('notifications.index'))->assertSee(__('notifications.rejected', ['reference' => $ref]));
        $this->get('/')->assertDontSee('data-testid="unread-count"', false);   // opening the list marks them read

        // Fix and resubmit.
        Livewire::test(TransactionForm::class, ['transaction' => $tx])
            ->set('quantities', [Item::where('name', 'CT 200/5')->value('id') => '2'])
            ->call('review')->assertHasNoErrors()->call('confirm');

        $tx->refresh();
        $this->assertSame(TransactionStatus::Pending, $tx->status);
        $this->assertSame($ref, $tx->reference);
        $this->assertNull($tx->rejection_reason);
        $this->assertNull($tx->reviewed_by);
        $this->assertSame(
            ['rejected', 'pending'],   // (the helper above creates the first "pending" without a history row)
            $tx->history()->pluck('to_status')->map->value->all(),
        );
    }

    // ------------------------------------------------------------ queue, counters, timeline

    public function test_queue_lists_pending_oldest_first(): void
    {
        $newer = $this->pending(TransactionType::Import, ['CT 200/5' => 1], submittedAt: '-1 hour');
        $older = $this->pending(TransactionType::Import, ['CT 200/5' => 1], submittedAt: '-2 days');
        $approved = $this->approved(TransactionType::Import, ['CT 200/5' => 1]);

        $this->actingAs($this->manager)->get(route('approvals.index'))
            ->assertOk()
            ->assertSeeInOrder([$older->reference, $newer->reference])
            ->assertDontSee($approved->reference);
    }

    public function test_after_a_review_the_manager_goes_to_the_next_pending(): void
    {
        $a = $this->pending(TransactionType::Import, ['CT 200/5' => 1], submittedAt: '-2 hours');
        $b = $this->pending(TransactionType::Import, ['CT 200/5' => 1], submittedAt: '-1 hour');

        $this->actingAs($this->manager)->post(route('approvals.approve', $a))->assertRedirect(route('transactions.show', $b));
        $this->post(route('approvals.approve', $b))->assertRedirect(route('approvals.index'));
    }

    public function test_pending_counter_is_on_every_page_for_managers_only(): void
    {
        $this->pending(TransactionType::Import, ['CT 200/5' => 1]);
        $this->pending(TransactionType::Import, ['CT 200/5' => 1]);

        foreach (['home', 'more', 'transactions.index', 'settings.items.index'] as $route) {
            $this->actingAs($this->manager)->get(route($route))->assertSee('<span data-testid="pending-count">2</span>', false);
        }
        $this->actingAs($this->controllerUser)->get('/')->assertDontSee('data-testid="pending-count"', false);
        $this->actingAs($this->auditor())->get('/')->assertDontSee('data-testid="pending-count"', false);
    }

    public function test_detail_page_shows_the_status_timeline(): void
    {
        $tx = $this->pending(TransactionType::Import, ['CT 200/5' => 1]);
        TransactionStatusHistory::create(['transaction_id' => $tx->id, 'from_status' => null, 'to_status' => 'pending', 'user_id' => $this->controllerUser->id]);
        $this->actingAs($this->manager)->post(route('approvals.reject', $tx), ['reason' => 'Wrong team chosen']);

        $this->actingAs($this->auditor())->get(route('transactions.show', $tx))
            ->assertSee(__('approvals.timeline'))
            ->assertSeeInOrder([__('transactions.status.pending'), __('transactions.status.rejected'), 'Wrong team chosen'])
            ->assertDontSee(route('approvals.reject', $tx));   // auditors only look
    }

    // ------------------------------------------------------------ all transactions filters

    public function test_manager_and_auditor_can_filter_all_transactions(): void
    {
        $kamaran = $this->team('Kamaran');
        $other = $this->controller();
        $a = $this->pending(TransactionType::Export, ['CT 200/5' => 1], $kamaran);
        $b = $this->pending(TransactionType::Import, ['Cable tie' => 5], by: $other);
        $b->update(['transaction_date' => now()->subDays(10)->toDateString()]);

        $this->actingAs($this->auditor());
        $see = fn (array $f) => $this->get(route('transactions.index', $f))->assertOk();

        $see(['type' => 'export'])->assertSee($a->reference)->assertDontSee($b->reference);
        $see(['team' => $kamaran->id])->assertSee($a->reference)->assertDontSee($b->reference);
        $see(['item' => Item::where('name', 'Cable tie')->value('id')])->assertSee($b->reference)->assertDontSee($a->reference);
        $see(['user' => $other->id])->assertSee($b->reference)->assertDontSee($a->reference);
        $see(['from' => now()->subDays(2)->toDateString()])->assertSee($a->reference)->assertDontSee($b->reference);
        $see(['to' => now()->subDays(5)->toDateString()])->assertSee($b->reference)->assertDontSee($a->reference);
        $see(['q' => substr($a->reference, -6)])->assertSee($a->reference)->assertDontSee($b->reference);
        $see(['status' => 'pending', 'type' => 'import'])->assertSee($b->reference)->assertDontSee($a->reference);

        $this->get(route('transactions.index', ['from' => '2026-05-01', 'to' => '2026-04-01']))->assertSessionHasErrors('to');
    }
}
