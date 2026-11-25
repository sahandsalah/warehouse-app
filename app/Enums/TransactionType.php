<?php

namespace App\Enums;

enum TransactionType: string
{
    case Import = 'import';   // Imported to warehouse
    case Export = 'export';   // Exported to team
    case Return = 'return';   // Returned by team

    public function label(): string
    {
        return __('transactions.type.'.$this->value);
    }
}
