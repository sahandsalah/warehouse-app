<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates the first Manager account (spec section 4).
 * Username and starting password come from .env (SEED_MANAGER_USERNAME / SEED_MANAGER_PASSWORD).
 * The password must be changed at first login. Does nothing if the username already exists.
 */
class ManagerSeeder extends Seeder
{
    public function run(): void
    {
        $username = Str::lower((string) config('app.seed_manager.username', 'manager'));
        $password = (string) config('app.seed_manager.password', '');

        if (User::where('username', $username)->exists()) {
            $this->command?->info("Manager '{$username}' already exists, skipped.");

            return;
        }

        if (strlen($password) < 8) {
            throw new RuntimeException('Set SEED_MANAGER_PASSWORD (at least 8 characters) in .env before seeding.');
        }

        $user = User::create([
            'name' => 'Manager',
            'username' => $username,
            'password' => $password,
            'language' => 'en',
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->setRole(Role::Manager);

        $this->command?->info("Manager '{$username}' created. Password is in .env; it must be changed at first login.");
    }
}
