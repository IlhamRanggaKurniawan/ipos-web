<?php

namespace App\Domain\Inventory;

use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class StockLedger
{
    public static function assertInTransaction(string $action): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException("{$action} wajib dipanggil di dalam transaksi database dokumen sumber (BR-06).");
        }
    }

    /** BR-04: hanya tipe goods yang punya stok. Pemanggil melewati jasa/non-inventory dan memecah rakitan menjadi komponen. */
    public static function assertStockItem(int $itemId, int $departmentId): Item
    {
        $item = Item::query()->find($itemId);

        if (! $item) {
            self::fail('Item tidak ditemukan pada perusahaan ini.');
        }

        if (! $item->hasStock()) {
            self::fail("Item {$item->code} bukan barang; tidak memiliki stok (BR-04).");
        }

        if (! Department::query()->whereKey($departmentId)->exists()) {
            self::fail('Departemen tidak ditemukan pada perusahaan ini.');
        }

        return $item;
    }

    /** Memastikan baris saldo ada lalu menguncinya sampai transaksi selesai. */
    public static function lockBalance(int $itemId, int $departmentId): StockBalance
    {
        DB::table('stock_balances')->insertOrIgnore([
            'company_id' => CurrentCompany::id(),
            'item_id' => $itemId,
            'department_id' => $departmentId,
            'qty_base' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return StockBalance::query()
            ->where('item_id', $itemId)->where('department_id', $departmentId)
            ->lockForUpdate()->firstOrFail();
    }

    /**
     * Dokumen dengan banyak baris wajib memproses baris dengan urutan ini agar dua transaksi
     * tidak saling mengunci silang (deadlock).
     *
     * @param array<int, array{item_id:int, department_id:int}> $lines
     */
    public static function sortLines(array $lines): array
    {
        usort($lines, fn ($a, $b) => [$a['item_id'], $a['department_id']] <=> [$b['item_id'], $b['department_id']]);

        return $lines;
    }

    public static function fail(string $message, string $key = 'stock'): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}