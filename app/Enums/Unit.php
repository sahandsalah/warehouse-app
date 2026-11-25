<?php

namespace App\Enums;

/**
 * Item units (Phase 0 decision #1/#2): metres allow decimals, pieces are whole numbers.
 */
enum Unit: string
{
    case Pieces = 'pcs';
    case Metres = 'm';

    public function allowsDecimals(): bool
    {
        return $this === self::Metres;
    }

    public function label(): string
    {
        return __('units.'.$this->value);
    }
}
