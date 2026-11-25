<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Support\AuditLogger;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'username', 'password', 'language', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /** The user's single role as an enum. */
    public function roleEnum(): ?Role
    {
        $name = $this->getRoleNames()->first();

        return $name ? Role::tryFrom($name) : null;
    }

    /** Give the user exactly one role, replacing any other, and log the change. */
    public function setRole(Role $role): void
    {
        $old = $this->roleEnum();
        $this->syncRoles([$role->value]);
        $this->unsetRelation('roles');

        if ($old !== $role) {
            AuditLogger::record('role_changed', $this, ['role' => $old?->value], ['role' => $role->value]);
        }
    }

    public function hasRoleEnum(Role $role): bool
    {
        return $this->hasRole($role->value);
    }
}
