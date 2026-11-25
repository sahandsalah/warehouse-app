<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => Str::lower(str_replace('.', '_', fake()->unique()->userName())),
            'password' => static::$password ??= Hash::make('password'),
            'language' => 'en',
            'is_active' => true,
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function manager(): static
    {
        return $this->afterCreating(fn (User $u) => $u->syncRoles([Role::Manager->value]));
    }

    public function controller(): static
    {
        return $this->afterCreating(fn (User $u) => $u->syncRoles([Role::Controller->value]));
    }

    public function auditor(): static
    {
        return $this->afterCreating(fn (User $u) => $u->syncRoles([Role::Auditor->value]));
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(['must_change_password' => true]);
    }
}
