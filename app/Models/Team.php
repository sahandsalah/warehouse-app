<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use Auditable;

    protected $fillable = ['name', 'is_other', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_other' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** Used in any transaction → may only be deactivated, never deleted (spec section 8). */
    public function isUsed(): bool
    {
        return $this->transactions()->exists();
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
