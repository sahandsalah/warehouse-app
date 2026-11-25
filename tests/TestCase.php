<?php

namespace Tests;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Tests run against the MariaDB/MySQL database "warehouse_app_test" (see phpunit.xml),
 * the same engine as production, so SQL behaves the same as in the real app.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([RolesAndPermissionsSeeder::class, MasterDataSeeder::class]);
    }

    protected function manager(array $attrs = []): User
    {
        return User::factory()->manager()->create($attrs);
    }

    protected function controller(array $attrs = []): User
    {
        return User::factory()->controller()->create($attrs);
    }

    protected function auditor(array $attrs = []): User
    {
        return User::factory()->auditor()->create($attrs);
    }

    /**
     * An APPROVED transaction (counts in stock), created directly for stock tests.
     *
     * @param  array<string, float|int>  $lines  item name => quantity
     */
    protected function approved(TransactionType $type, array $lines, ?Team $team = null, ?string $otherName = null, ?User $by = null): Transaction
    {
        static $refNo = 900000;
        $tx = Transaction::create([
            'reference' => 'WH-1999-'.(++$refNo),
            'type' => $type,
            'team_id' => $team?->id,
            'other_team_name' => $otherName,
            'imported_from' => $type === TransactionType::Import ? 'Supplier' : null,
            'transaction_date' => now()->toDateString(),
            'receipt_image_path' => 'receipts/test.jpg',
            'status' => TransactionStatus::Approved,
            'created_by' => ($by ?? User::factory()->controller()->create())->id,
        ]);
        foreach ($lines as $name => $qty) {
            $tx->lines()->create(['item_id' => Item::where('name', $name)->value('id'), 'quantity' => $qty]);
        }

        return $tx;
    }

    /** A minimal saved transaction that uses $item (and optionally $team), for "is used" rules. */
    protected function transactionUsing(?Item $item = null, ?Team $team = null, string|float $qty = 1): Transaction
    {
        $tx = Transaction::create([
            'type' => $team ? TransactionType::Export : TransactionType::Import,
            'team_id' => $team?->id,
            'imported_from' => $team ? null : 'Test supplier',
            'transaction_date' => now()->toDateString(),
            'status' => TransactionStatus::Draft,
            'created_by' => User::factory()->controller()->create()->id,
        ]);
        if ($item) {
            $tx->lines()->create(['item_id' => $item->id, 'quantity' => $qty]);
        }

        return $tx;
    }
}
