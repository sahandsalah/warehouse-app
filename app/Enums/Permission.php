<?php

namespace App\Enums;

/**
 * Permission names used with spatie/laravel-permission and the `can:` middleware.
 * Mapping to roles lives in Role::permissions().
 */
final class Permission
{
    public const TransactionsCreate = 'transactions.create';     // create / edit own draft or rejected

    public const TransactionsApprove = 'transactions.approve';   // approve or reject pending

    public const TransactionsViewAll = 'transactions.view_all';  // see every transaction and receipt

    public const StockView = 'stock.view';

    public const ReportsView = 'reports.view';                   // reports + Excel/PDF export

    public const AuditView = 'audit.view';

    public const SettingsManage = 'settings.manage';             // users, items, teams

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::TransactionsCreate, self::TransactionsApprove, self::TransactionsViewAll,
            self::StockView, self::ReportsView, self::AuditView, self::SettingsManage,
        ];
    }
}
