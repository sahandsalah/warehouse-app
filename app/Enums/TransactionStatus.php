<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('transactions.status.'.$this->value);
    }

    /** Tailwind classes for the colour badge (spec section 9). */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-slate-200 text-slate-800',
            self::Pending => 'bg-amber-100 text-amber-900',
            self::Approved => 'bg-green-100 text-green-900',
            self::Rejected => 'bg-red-100 text-red-900',
        };
    }
}
