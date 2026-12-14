<?php

namespace App\Domain\Inventory\Reports;

use App\Domain\Inventory\Models\StockMovement;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SourceDocuments
{
    /** source_type => [label, tabel dokumen yang punya kolom number atau null]. Tahap 6-7 menambah pembelian dan penjualan. */
    private const TYPES = [
        'opening_stock' => ['Saldo awal stok', null],
        'stock_adjustment' => ['Item masuk/keluar', 'stock_adjustments'],
        'stock_opname' => ['Stok opname', 'stock_opnames'],
        'stock_transfer' => ['Transfer gudang', 'stock_transfers'],
        'purchase' => ['Pembelian', 'purchases'],
        'purchase_return' => ['Retur beli', 'purchase_returns'],
        'sale' => ['Penjualan', 'sales'],
        'sale_return' => ['Retur jual', 'sale_returns'],
    ];

    /**
     * @param  Collection<int, StockMovement>  $movements
     * @return array<string, string> "type:id" => label
     */
    public static function labels(Collection $movements): array
    {
        $labels = [];

        foreach ($movements->groupBy('source_type') as $type => $group) {
            [$label, $table] = self::TYPES[$type] ?? [$type, null];

            $ids = $group->pluck('source_id')->unique()->all();
            $numbers = $table
                ? DB::table($table)->where('company_id', CurrentCompany::id())->whereIn('id', $ids)->pluck('number', 'id')
                : collect();

            foreach ($ids as $id) {
                $labels["{$type}:{$id}"] = $numbers->has($id)
                    ? "{$label} {$numbers[$id]}"
                    : ($table ? "{$label} #{$id}" : $label);
            }
        }

        return $labels;
    }
}
