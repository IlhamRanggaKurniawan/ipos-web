<?php

namespace App\Domain\Settings\Actions;

final class PermissionRegistry
{
    public const ACTIONS = ['view', 'create', 'update', 'delete'];

    public const ROLES = ['Administrator', 'Kasir', 'Staf Penjualan', 'Staf Pembelian', 'Staf Gudang', 'Akuntan', 'Pemilik'];

    /** Pola izin bawaan per peran (§9). Administrator memegang semua. */
    private const ROLE_PATTERNS = [
        'Kasir' => ['master.item.view', 'master.customer.view', 'sales.pos.view', 'sales.pos.create'],
        'Staf Penjualan' => ['master.*.view', 'sales.*.view', 'sales.*.create', 'sales.*.update'],
        'Staf Pembelian' => ['master.*.view', 'purchasing.*.view', 'purchasing.*.create', 'purchasing.*.update'],
        'Staf Gudang' => ['master.*.view', 'inventory.*.view', 'inventory.*.create', 'inventory.*.update'],
'Akuntan' => ['master.*.view', 'accounting.*', 'process.*', 'report.*', 'purchasing.payable.view', 'purchasing.payable_payment.view', 'sales.receivable.view', 'sales.receivable_payment.view'],        'Pemilik' => ['report.*.view'],
    ];

    /** modul => daftar form. Tahap berikutnya menambah modul di sini. */
    public static function forms(): array
    {
        return [
            'master' => ['item', 'item_category', 'brand', 'unit', 'department', 'bank', 'supplier', 'customer_group', 'customer', 'salesperson', 'stock_card'],
            'settings' => ['user', 'role', 'company', 'general', 'numbering', 'backup'],
            'process' => ['period'],
            'report' => \App\Domain\Reports\ReportRegistry::forms(),
            'accounting' => ['account', 'account_setting', 'journal', 'cash_transaction', 'opening_balance', 'opening_payable', 'opening_receivable'],
            'inventory' => ['stock_position', 'opening_stock', 'adjustment_in', 'adjustment_out', 'opname', 'transfer', 'stock_minimum', 'stock_mutation'],
            'purchasing' => ['purchase_order', 'purchase', 'purchase_return', 'payable_payment', 'payable', 'price_history'],
            'sales' => ['sale_order', 'sale', 'sale_return', 'receivable_payment', 'receivable', 'price_history', 'pos'],
        ];
    }

    public static function all(): array
    {
        $names = [];

        foreach (self::forms() as $module => $forms) {
            foreach ($forms as $form) {
                foreach (self::ACTIONS as $action) {
                    $names[] = "{$module}.{$form}.{$action}";
                }
            }
        }

        return $names;
    }

    public static function defaultsFor(string $role): array
    {
        if ($role === 'Administrator') {
            return self::all();
        }

        $patterns = self::ROLE_PATTERNS[$role] ?? [];

        return array_values(array_filter(self::all(), function (string $name) use ($patterns) {
            foreach ($patterns as $pattern) {
                if (fnmatch($pattern, $name)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
