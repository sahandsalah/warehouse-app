<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Item;
use App\Models\Team;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every screen that exists in Phase 1 against the role table in spec section 4.
 * Blocked actions must be refused by the SERVER (403), not just hidden.
 */
class PermissionsTest extends TestCase
{
    /** route name => [manager, controller, auditor] allowed? */
    public static function pages(): array
    {
        return [
            'home' => ['home', true, true, true],
            'more' => ['more', true, true, true],
            'profile' => ['profile', true, true, true],
            'new transaction' => ['transactions.create', false, true, false],
            'transactions list' => ['transactions.index', true, true, true],
            'approvals' => ['approvals.index', true, false, false],
            'stock' => ['stock.index', true, true, true],
            'reports' => ['reports.index', true, false, true],
            'audit log' => ['audit.index', true, false, true],
            'settings' => ['settings.index', true, false, false],
            'users' => ['settings.users.index', true, false, false],
            'new user form' => ['settings.users.create', true, false, false],
            'items' => ['settings.items.index', true, false, false],
            'teams' => ['settings.teams.index', true, false, false],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_access_per_role(string $route, bool $manager, bool $controller, bool $auditor): void
    {
        foreach ([[Role::Manager, $manager], [Role::Controller, $controller], [Role::Auditor, $auditor]] as [$role, $allowed]) {
            $user = User::factory()->create();
            $user->setRole($role);

            $response = $this->actingAs($user)->get(route($route));

            $allowed
                ? $response->assertOk()
                : $response->assertForbidden()->assertSee(__('errors.forbidden_title'));
        }
    }

    public function test_controller_and_auditor_cannot_change_master_data_or_users_on_the_server(): void
    {
        $item = Item::first();
        $team = Team::where('is_other', false)->first();
        $someone = $this->controller();

        foreach ([$this->controller(), $this->auditor()] as $user) {
            $this->actingAs($user);
            $this->post(route('settings.items.store'), ['name' => 'Hack', 'unit' => 'pcs'])->assertForbidden();
            $this->put(route('settings.items.update', $item), ['name' => 'Hack', 'unit' => 'pcs'])->assertForbidden();
            $this->delete(route('settings.items.destroy', $item))->assertForbidden();
            $this->post(route('settings.items.move', [$item, 'down']))->assertForbidden();
            $this->post(route('settings.teams.store'), ['name' => 'Hack'])->assertForbidden();
            $this->put(route('settings.teams.update', $team), ['name' => 'Hack'])->assertForbidden();
            $this->delete(route('settings.teams.destroy', $team))->assertForbidden();
            $this->post(route('settings.users.store'), ['name' => 'X', 'username' => 'x1', 'role' => 'manager',
                'language' => 'en', 'password' => 'Secret123', 'password_confirmation' => 'Secret123'])->assertForbidden();
            $this->put(route('settings.users.update', $someone), ['name' => 'X', 'username' => 'x1', 'role' => 'manager', 'language' => 'en'])->assertForbidden();
            $this->put(route('settings.users.password', $someone), ['new_password' => 'Secret123', 'new_password_confirmation' => 'Secret123'])->assertForbidden();
        }

        $this->assertDatabaseMissing('items', ['name' => 'Hack']);
        $this->assertDatabaseMissing('teams', ['name' => 'Hack']);
        $this->assertDatabaseMissing('users', ['username' => 'x1']);
        $this->assertTrue($someone->fresh()->hasRoleEnum(Role::Controller));
    }

    public function test_bottom_navigation_shows_only_the_tabs_the_role_can_use(): void
    {
        $this->actingAs($this->controller())->get('/')
            ->assertSee(route('transactions.create'))
            ->assertSee(route('stock.index'))
            ->assertSee(__('home.new_transaction'));

        $this->actingAs($this->manager())->get('/')
            ->assertDontSee(route('transactions.create'))
            ->assertSee(__('home.waiting_approval', ['count' => 0]));

        $this->actingAs($this->auditor())->get('/')
            ->assertDontSee(route('transactions.create'))
            ->assertDontSee(route('approvals.index'));
    }

    public function test_more_menu_shows_only_allowed_links(): void
    {
        $this->actingAs($this->manager())->get(route('more'))
            ->assertSee(route('settings.index'))->assertSee(route('reports.index'))->assertSee(route('audit.index'));

        $this->actingAs($this->auditor())->get(route('more'))
            ->assertDontSee(route('settings.index'))->assertSee(route('reports.index'))->assertSee(route('audit.index'));

        $this->actingAs($this->controller())->get(route('more'))
            ->assertDontSee(route('settings.index'))->assertDontSee(route('reports.index'))->assertDontSee(route('audit.index'));
    }

    public function test_every_user_has_exactly_one_role(): void
    {
        $user = $this->controller();
        $user->setRole(Role::Auditor);
        $user->setRole(Role::Manager);

        $this->assertSame(['manager'], $user->fresh()->getRoleNames()->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_changed', 'model_id' => $user->id]);
    }
}
