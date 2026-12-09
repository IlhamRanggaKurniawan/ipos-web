<?php

namespace App\Domain\Inventory;

final class StockDocuments
{
    /** slug => label, nama form izin (inventory.{form}.aksi), dan source_type di buku stok/jurnal */
    public const KINDS = [
        'adjustment-in' => ['label' => 'Item Masuk', 'form' => 'adjustment_in', 'source' => 'stock_adjustment'],
        'adjustment-out' => ['label' => 'Item Keluar', 'form' => 'adjustment_out', 'source' => 'stock_adjustment'],
        'opname' => ['label' => 'Stok Opname', 'form' => 'opname', 'source' => 'stock_opname'],
        'transfer' => ['label' => 'Transfer Gudang', 'form' => 'transfer', 'source' => 'stock_transfer'],
    ];

    public static function config(string $kind): array
    {
        return self::KINDS[$kind] ?? abort(404);
    }
}