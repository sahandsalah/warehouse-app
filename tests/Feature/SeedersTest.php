<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\Unit;
use App\Models\Item;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\ManagerSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use RuntimeException;
use Tests\TestCase;

/** Seeded data: roles, the 34 items, the 13 teams and the first Manager (spec sections 4 and 8 + Phase 0 answers). */
class SeedersTest extends TestCase
{
    public function test_34_items_in_form_order_with_cables_in_metres(): void
    {
        $items = Item::ordered()->get();

        $this->assertCount(34, $items);
        $this->assertSame(array_column(MasterDataSeeder::ITEMS, 0), $items->pluck('name')->all());
        $this->assertSame('CT Enclosure', $items->first()->name);
        $this->assertSame('Screw 19', $items->last()->name);
        $this->assertEqualsCanonicalizing(
            ['NYY cable 3x2.5mm', 'NYY cable 1x2.5mm', 'Cable 1x95', 'Cable 1x150'],
            Item::where('unit', Unit::Metres->value)->pluck('name')->all(),
        );
        $this->assertSame(30, Item::where('unit', Unit::Pieces->value)->count());
        $this->assertSame(34, Item::active()->count());
    }

    public function test_13_teams_with_ali_added_and_other_fixed_last(): void
    {
        $teams = Team::ordered()->get();

        $this->assertCount(13, $teams);
        $this->assertSame([
            'Kamaran', 'Shwan', 'Handren', 'Rzgar', 'Hasan', 'Arkan', 'Shalaw',
            'Abdulsalam', 'Diyar', 'Ali Salah', 'Jihad', 'Ali', 'Other',
        ], $teams->pluck('name')->all());
        $this->assertTrue($teams->last()->is_other);
        $this->assertSame(1, Team::where('is_other', true)->count());
    }

    public function test_roles_have_exactly_the_permissions_from_the_spec_table(): void
    {
        $manager = User::factory()->manager()->create();
        $controller = User::factory()->controller()->create();
        $auditor = User::factory()->auditor()->create();

        $expect = [
            // permission => [manager, controller, auditor]
            Permission::TransactionsCreate => [false, true, false],
            Permission::TransactionsApprove => [true, false, false],
            Permission::TransactionsViewAll => [true, false, true],
            Permission::StockView => [true, true, true],
            Permission::ReportsView => [true, false, true],
            Permission::AuditView => [true, false, true],
            Permission::SettingsManage => [true, false, false],
        ];

        foreach ($expect as $permission => [$m, $c, $a]) {
            $this->assertSame($m, $manager->can($permission), "manager / $permission");
            $this->assertSame($c, $controller->can($permission), "controller / $permission");
            $this->assertSame($a, $auditor->can($permission), "auditor / $permission");
        }
    }

    public function test_seeders_can_run_twice_without_duplicates(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, MasterDataSeeder::class]);

        $this->assertSame(34, Item::count());
        $this->assertSame(13, Team::count());
    }

    public function test_first_manager_is_created_and_must_change_password(): void
    {
        config(['app.seed_manager.username' => 'Boss', 'app.seed_manager.password' => 'StartPass1']);
        $this->seed(ManagerSeeder::class);

        $user = User::where('username', 'boss')->firstOrFail();
        $this->assertTrue($user->hasRoleEnum(Role::Manager));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);

        // Logging in sends them straight to "change password".
        $this->post(route('login.store'), ['username' => 'boss', 'password' => 'StartPass1']);
        $this->get('/')->assertRedirect(route('password.edit'));

        // Running again does not create a second one.
        $this->seed(ManagerSeeder::class);
        $this->assertSame(1, User::where('username', 'boss')->count());
    }

    public function test_manager_seeder_refuses_a_missing_or_short_password(): void
    {
        config(['app.seed_manager.username' => 'boss2', 'app.seed_manager.password' => '']);

        $this->expectException(RuntimeException::class);
        $this->seed(ManagerSeeder::class);
    }
}
