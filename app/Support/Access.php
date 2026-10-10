<?php

namespace App\Support;

use App\Models\User;

final class Access
{
    public const VIEW_SALES = 'sales.view';

    public const SUPERVISE_SHIFTS = 'shifts.supervise';

    public const MANAGE_CATALOG = 'catalog.manage';

    public const MANAGE_INVENTORY = 'inventory.manage';

    public const VIEW_STOCK_RECEIVING = 'stock-receiving.view';

    public const CREATE_STOCK_RECEIVING = 'stock-receiving.create';

    public const COMPLETE_STOCK_RECEIVING = 'stock-receiving.complete';

    public const MANAGE_CUSTOMERS = 'customers.manage';

    public const VIEW_REPORTS = 'reports.view';

    public const MANAGE_RETURNS = 'returns.manage';

    public const MANAGE_TEAM = 'team.manage';

    public const MANAGE_POS_MACHINES = 'pos_machines.manage';

    public const MANAGE_STORE = 'store.manage';

    public const MANAGE_BRANCHES = 'branches.manage';

    public const MANAGE_SUPPLIERS = 'suppliers.manage';

    public const PRINT_LABELS = 'labels.print';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::VIEW_SALES, self::SUPERVISE_SHIFTS, self::MANAGE_CATALOG, self::MANAGE_INVENTORY,
            self::VIEW_STOCK_RECEIVING, self::CREATE_STOCK_RECEIVING, self::COMPLETE_STOCK_RECEIVING,
            self::MANAGE_CUSTOMERS, self::VIEW_REPORTS, self::MANAGE_RETURNS,
            self::MANAGE_TEAM, self::MANAGE_POS_MACHINES, self::MANAGE_STORE, self::MANAGE_BRANCHES, self::MANAGE_SUPPLIERS,
            self::PRINT_LABELS,
        ];
    }

    /** @return list<string> */
    public static function forRole(string $role): array
    {
        $cashier = [];
        $manager = [
            self::VIEW_SALES, self::SUPERVISE_SHIFTS, self::MANAGE_CATALOG,
            self::MANAGE_INVENTORY,
            self::VIEW_STOCK_RECEIVING, self::CREATE_STOCK_RECEIVING, self::COMPLETE_STOCK_RECEIVING,
            self::MANAGE_CUSTOMERS, self::VIEW_REPORTS,
            self::MANAGE_RETURNS, self::MANAGE_SUPPLIERS,
            self::PRINT_LABELS,
        ];
        $admin = [
            self::VIEW_SALES, self::SUPERVISE_SHIFTS, self::MANAGE_CATALOG,
            self::MANAGE_INVENTORY,
            self::VIEW_STOCK_RECEIVING, self::CREATE_STOCK_RECEIVING, self::COMPLETE_STOCK_RECEIVING,
            self::MANAGE_CUSTOMERS, self::VIEW_REPORTS,
            self::MANAGE_RETURNS,
            self::MANAGE_TEAM, self::MANAGE_POS_MACHINES, self::MANAGE_STORE, self::MANAGE_BRANCHES,
            self::MANAGE_SUPPLIERS,
            self::PRINT_LABELS,
        ];

        return match ($role) {
            User::ROLE_CASHIER => $cashier,
            User::ROLE_MANAGER => $manager,
            User::ROLE_ADMIN => $admin,
            default => [],
        };
    }

    public static function allows(User $user, string $ability): bool
    {
        return $user->is_active && in_array($ability, self::forRole($user->role), true);
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            User::ROLE_ADMIN => 'Admin',
            User::ROLE_MANAGER => 'Manager',
            default => 'Operator Kasir',
        };
    }

    /** @return array<string, list<string>> */
    public static function roleSummaries(): array
    {
        return [
            User::ROLE_CASHIER => ['Kasir & checkout', 'Shift sendiri', 'Riwayat penjualan'],
            User::ROLE_MANAGER => ['Pantau penjualan', 'Produk & Inventory', 'Retur & pembatalan', 'Laporan', 'Pemasok'],
            User::ROLE_ADMIN => ['Data master', 'Kelola staf', 'Mesin POS', 'Cabang & konfigurasi', 'Retur', 'Laporan'],
        ];
    }
}
