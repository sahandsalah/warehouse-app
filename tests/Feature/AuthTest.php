<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Login, lockout, "remember me", inactive accounts and the forced password change (spec sections 4, 9, 10). */
class AuthTest extends TestCase
{
    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('settings.users.index'))->assertRedirect(route('login'));
    }

    public function test_login_page_shows_and_has_no_sign_up(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee(__('auth.username'))
            ->assertDontSee('Register')
            ->assertDontSee('email', false);
    }

    public function test_user_logs_in_with_username_case_insensitive_and_it_is_audited(): void
    {
        $user = $this->controller(['username' => 'shwan']);

        $this->post(route('login.store'), ['username' => '  SHWAN ', 'password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $user->id]);
    }

    public function test_wrong_password_fails_and_is_audited(): void
    {
        $user = $this->controller(['username' => 'shwan']);

        $this->from(route('login'))->post(route('login.store'), ['username' => 'shwan', 'password' => 'wrong-pass'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $log = AuditLog::where('action', 'login_failed')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('shwan', $log->new_values['username']);
        $this->assertNotNull($log->ip);
    }

    public function test_unknown_username_fails_and_is_audited_without_user(): void
    {
        $this->post(route('login.store'), ['username' => 'nobody', 'password' => 'whatever1'])
            ->assertSessionHasErrors('username');

        $this->assertDatabaseHas('audit_logs', ['action' => 'login_failed', 'user_id' => null]);
    }

    public function test_five_wrong_tries_lock_the_account_for_15_minutes(): void
    {
        $this->controller(['username' => 'shwan']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['username' => 'shwan', 'password' => 'wrong-pass']);
        }

        // 6th try with the RIGHT password is still refused.
        $this->post(route('login.store'), ['username' => 'shwan', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => __('auth.throttle_minutes', ['minutes' => 15])]);
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'login_locked']);

        // After 15 minutes it works again.
        $this->travel(16)->minutes();
        $this->post(route('login.store'), ['username' => 'shwan', 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::factory()->controller()->inactive()->create(['username' => 'old']);

        $this->post(route('login.store'), ['username' => 'old', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => __('auth.inactive')]);
        $this->assertGuest();
    }

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $user = $this->controller();
        $this->actingAs($user)->get('/')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_remember_me_sets_a_remember_cookie(): void
    {
        $this->controller(['username' => 'shwan']);

        $response = $this->post(route('login.store'), ['username' => 'shwan', 'password' => 'password', 'remember' => '1']);

        $response->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_session_lifetime_is_8_hours(): void
    {
        $this->assertSame(480, (int) config('session.lifetime'));
    }

    public function test_user_with_starting_password_must_change_it_first(): void
    {
        $user = User::factory()->controller()->mustChangePassword()->create();

        $this->actingAs($user)->get('/')->assertRedirect(route('password.edit'));
        $this->actingAs($user)->get(route('stock.index'))->assertRedirect(route('password.edit'));
        $this->actingAs($user)->get(route('password.edit'))->assertOk()->assertSee(__('auth.must_change_password'));

        $this->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertRedirect(route('home'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->get('/')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_changed', 'user_id' => $user->id]);
    }

    public function test_new_password_rules(): void
    {
        $user = $this->controller();
        $this->actingAs($user);

        // Too short
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        // Same as current
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        // Wrong current password
        $this->put(route('password.update'), ['current_password' => 'nope-nope', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])
            ->assertSessionHasErrors('current_password');
        // Confirmation mismatch
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'NewSecret123', 'password_confirmation' => 'Other12345'])
            ->assertSessionHasErrors('password');
    }

    public function test_passwords_are_hashed_and_never_logged(): void
    {
        $user = $this->controller();
        $this->assertNotSame('password', $user->getRawOriginal('password'));

        $user->update(['password' => 'AnotherSecret1']);
        $log = AuditLog::where('action', 'updated')->where('model', 'User')->latest('id')->firstOrFail();
        $this->assertSame('(changed)', $log->new_values['password']);
        $this->assertStringNotContainsString('AnotherSecret1', json_encode($log->getAttributes()));
    }

    public function test_logout_is_audited(): void
    {
        $user = $this->controller();
        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'logout', 'user_id' => $user->id]);
    }
}
