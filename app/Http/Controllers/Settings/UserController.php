<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Manager-only user management (spec section 4). There is no public sign-up.
 * New users and reset passwords must be changed at the next login.
 * Users are deactivated, never deleted, so their history stays intact.
 */
class UserController extends Controller
{
    public function index(): View
    {
        $users = User::with('roles')->orderByDesc('is_active')->orderBy('name')->get();

        return view('settings.users.index', compact('users'));
    }

    public function create(): View
    {
        return view('settings.users.form', ['user' => new User(['language' => 'en', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'password' => $data['password'],
                'language' => $data['language'],
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $user->setRole(Role::from($data['role']));
        });

        return redirect()->route('settings.users.index')->with('success', __('settings.user_created'));
    }

    public function edit(User $user): View
    {
        return view('settings.users.form', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $newRole = Role::from($data['role']);
        $active = $request->boolean('is_active');

        $this->guardAgainstLockout($request->user(), $user, $newRole, $active);

        DB::transaction(function () use ($user, $data, $newRole, $active) {
            $user->update([
                'name' => $data['name'],
                'username' => $data['username'],
                'language' => $data['language'],
                'is_active' => $active,
            ]);
            $user->setRole($newRole);
        });

        return redirect()->route('settings.users.index')->with('success', __('settings.user_updated'));
    }

    /** Manager sets a temporary password; the user must change it at next login. */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'new_password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user->update(['password' => $data['new_password'], 'must_change_password' => true]);
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();
        DB::table('sessions')->where('user_id', $user->id)->delete();   // log out their open sessions
        AuditLogger::record('password_reset', $user);

        return redirect()->route('settings.users.edit', $user)->with('success', __('settings.password_reset_done'));
    }

    private function validated(Request $request, ?User $user): array
    {
        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash:ascii',
                Rule::unique('users', 'username')->ignore($user?->id)],
            'role' => ['required', new Enum(Role::class)],
            'language' => ['required', Rule::in(array_keys(config('app.locales')))],
        ];
        if (! $user) {
            $rules['password'] = ['required', 'confirmed', Password::min(8)];
        }

        return $request->validate($rules);
    }

    /** A Manager cannot lock themselves out, and there must always be one active Manager. */
    private function guardAgainstLockout(User $actor, User $target, Role $newRole, bool $active): void
    {
        if ($actor->is($target) && (! $active || $newRole !== Role::Manager)) {
            throw ValidationException::withMessages(['role' => __('settings.cannot_change_self')]);
        }

        $wasActiveManager = $target->is_active && $target->hasRoleEnum(Role::Manager);
        $staysActiveManager = $active && $newRole === Role::Manager;

        if ($wasActiveManager && ! $staysActiveManager) {
            $otherManagers = User::role(Role::Manager->value)->where('is_active', true)
                ->whereKeyNot($target->id)->count();
            if ($otherManagers === 0) {
                throw ValidationException::withMessages(['role' => __('settings.last_manager')]);
            }
        }
    }
}
