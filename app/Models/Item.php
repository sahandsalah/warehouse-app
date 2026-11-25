<?php

namespace App\Models;

use App\Enums\Unit;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    use Auditable;

    protected $fillable = ['name', 'unit', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['unit' => Unit::class, 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransactionLine::class);
    }

    /** Used in any transaction → may only be deactivated, never deleted (spec section 8). */
    public function isUsed(): bool
    {
        return $this->lines()->exists();
    }

    /** True if any saved quantity has a fraction (then the unit cannot switch to pieces). */
    public function hasFractionalQuantities(): bool
    {
        return $this->lines()->whereRaw('ROUND(quantity, 0) <> quantity')->exists();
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
