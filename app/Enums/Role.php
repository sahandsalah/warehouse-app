<?php

namespace App\Enums;

/**
 * The three roles from spec section 4. Every user has exactly one.
 */
enum Role: string
{
    case Manager = 'manager';
    case Controller = 'controller';   // Inventory Controller
    case Auditor = 'auditor';

    public function label(): string
    {
        return __('roles.'.$this->value);
    }

    /**
     * Permission names granted to this role (spec section 4 table).
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Manager => [
                Permission::TransactionsApprove, Permission::TransactionsViewAll,
                Permission::StockView, Permission::ReportsView, Permission::AuditView,
                Permission::SettingsManage,
            ],
            self::Controller => [
                Permission::TransactionsCreate, Permission::StockView,
            ],
            self::Auditor => [
                Permission::TransactionsViewAll, Permission::StockView,
                Permission::ReportsView, Permission::AuditView,
            ],
        };
    }
}
