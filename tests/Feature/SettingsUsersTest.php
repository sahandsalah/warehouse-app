<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Manager creates and manages all accounts (spec section 4). */
class SettingsUsersTest extends TestCase
{
    private function newUserData(array $override = []): array
    {
        return array_merge([
            'name' => 'Shwan Ali',
            'username' => 'Shwan.Ali',
            'role' => Role::Controller->value,
            'language' => 'ckb',
            'password' => 'StartPass1',
            'password_confirmation' => 'StartPass1',
        ], $override);
    }

    public function test_manager_creates_a_user_who_must_change_password(): void
    {
        $this->actingAs($this->manager())
            ->post(route('settings.users.store'), $this->newUserData(['username' => 'Shwan_Ali']))
            ->assertRedirect(route('settings.users.index'));

        $user = User::where('username', 'shwan_ali')->firstOrFail();   // stored lowercase
        $this->assertTrue($user->hasRoleEnum(Role::Controller));
        $this->assertTrue($user->must_change_password);
        $this->assertSame('ckb', $user->language);
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'model' => 'User', 'model_id' => $user->id]);
    }

    public function test_username_rules(): void
    {
        $this->controller(['username' => 'taken']);
        $this->actingAs($this->manager());

        $this->post(route('settings.users.store'), $this->newUserData(['username' => 'TAKEN']))->assertSessionHasErrors('username');
        $this->post(route('settings.users.store'), $this->newUserData(['username' => 'has space']))->assertSessionHasErrors('username');
        $this->post(route('settings.users.store'), $this->newUserData(['username' => 'ab']))->assertSessionHasErrors('username');
        $this->post(route('settings.users.store'), $this->newUserData(['username' => 'ok-user', 'password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors('password');
        $this->post(route('settings.users.store'), $this->newUserData(['username' => 'ok-user', 'role' => 'superadmin']))
            ->assertSessionHasErrors('role');
    }

    public function test_manager_edits_role_and_deactivates_a_user(): void
    {
        $user = $this->controller();

        $this->actingAs($this->manager())->put(route('settings.users.update', $user), [
            'name' => 'New Name', 'username' => $user->username, 'role' => Role::Auditor->value,
            'language' => 'en', 'is_active' => '0',
        ])->assertRedirect(route('settings.users.index'));

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame(['auditor'], $user->getRoleNames()->all());
        $this->assertFalse($user->is_active);
    }

    public function test_manager_cannot_lock_themselves_out(): void
    {
        $me = $this->manager();
        $this->manager();   // another active manager exists, still not allowed on self

        $this->actingAs($me)->put(route('settings.users.update', $me), [
            'name' => $me->name, 'username' => $me->username, 'role' => Role::Manager->value, 'language' => 'en', 'is_active' => '0',
        ])->assertSessionHasErrors('role');

        $this->actingAs($me)->put(route('settings.users.update', $me), [
            'name' => $me->name, 'username' => $me->username, 'role' => Role::Auditor->value, 'language' => 'en', 'is_active' => '1',
        ])->assertSessionHasErrors('role');

        $this->assertTrue($me->fresh()->is_active);
        $this->assertTrue($me->fresh()->hasRoleEnum(Role::Manager));
    }

    public function test_manager_can_demote_another_manager_and_one_active_manager_always_remains(): void
    {
        $me = $this->manager();
        $other = $this->manager();

        $this->actingAs($me)->put(route('settings.users.update', $other), [
            'name' => $other->name, 'username' => $other->username, 'role' => Role::Controller->value, 'language' => 'en', 'is_active' => '1',
        ])->assertRedirect(route('settings.users.index'))->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->hasRoleEnum(Role::Controller));

        // Now $me is the only active Manager and cannot step down.
        $this->actingAs($me)->put(route('settings.users.update', $me), [
            'name' => $me->name, 'username' => $me->username, 'role' => Role::Auditor->value, 'language' => 'en', 'is_active' => '1',
        ])->assertSessionHasErrors('role');
        $this->assertSame(1, User::role(Role::Manager->value)->where('is_active', true)->count());
    }

    public function test_reset_password_forces_change_and_ends_their_sessions(): void
    {
        $user = $this->controller();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->manager())->put(route('settings.users.password', $user), [
            'new_password' => 'TempPass99', 'new_password_confirmation' => 'TempPass99',
        ])->assertRedirect(route('settings.users.edit', $user));

        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_reset', 'model_id' => $user->id]);

        auth()->logout();
        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'TempPass99']);
        $this->get('/')->assertRedirect(route('password.edit'));
    }

    public function test_users_are_never_deleted(): void
    {
        $user = $this->controller();
        $this->actingAs($this->manager())->delete('/settings/users/'.$user->id)->assertStatus(405);
        $this->assertModelExists($user);
    }
}
