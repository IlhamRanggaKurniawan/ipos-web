<?php

namespace App\Domain\Inventory\Reports;

use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Master\Models\Item;
use App\Support\Decimal;
use Illuminate\Pagination\LengthAwarePaginator;

final class StockMinimumQuery
{
    public function handle(string $mode, ?int $departmentId, string $search): LengthAwarePaginator
    {
        return $mode === 'department' ? $this->perDepartment($departmentId, $search) : $this->total($search);
    }

    /** Stok total semua gudang di bawah min_stock. Barang tanpa saldo dihitung stok 0. */
    private function total(string $search): LengthAwarePaginator
    {
        return Item::query()
            ->leftJoin('stock_balances', 'stock_balances.item_id', '=', 'items.id')
            ->join('units', 'units.id', '=', 'items.base_unit_id')
            ->where('items.type', 'goods')->where('items.min_stock', '>', 0)
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('items.code', 'ilike', "%{$search}%")->orWhere('items.name', 'ilike', "%{$search}%")
            ))
            ->groupBy('items.id', 'items.code', 'items.name', 'items.min_stock', 'units.name')
            ->havingRaw('COALESCE(SUM(stock_balances.qty_base), 0) < items.min_stock')
            ->select(['items.id', 'items.code', 'items.name', 'items.min_stock', 'units.name as unit'])
            ->selectRaw('COALESCE(SUM(stock_balances.qty_base), 0) AS stock')
            ->orderBy('items.code')
            ->paginate(20)->withQueryString()
            ->through(fn ($r) => $this->row($r->id, $r->code, $r->name, null, $r->unit, (string) $r->min_stock, (string) $r->stock));
    }

    /** Stok per gudang di bawah min_stock; hanya gudang yang punya baris saldo. [VERIFIKASI] */
    private function perDepartment(?int $departmentId, string $search): LengthAwarePaginator
    {
        return StockBalance::query()
            ->join('items', 'items.id', '=', 'stock_balances.item_id')
            ->join('departments', 'departments.id', '=', 'stock_balances.department_id')
            ->join('units', 'units.id', '=', 'items.base_unit_id')
            ->where('items.type', 'goods')->whereNull('items.deleted_at')->where('items.min_stock', '>', 0)
            ->whereColumn('stock_balances.qty_base', '<', 'items.min_stock')
            ->when($departmentId !== null, fn ($q) => $q->where('stock_balances.department_id', $departmentId))
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('items.code', 'ilike', "%{$search}%")->orWhere('items.name', 'ilike', "%{$search}%")
            ))
            ->select([
                'items.id as item_id', 'items.code', 'items.name', 'items.min_stock',
                'units.name as unit', 'departments.name as department', 'stock_balances.qty_base as stock',
            ])
            ->orderBy('items.code')->orderBy('departments.code')
            ->paginate(20)->withQueryString()
            ->through(fn ($r) => $this->row($r->item_id, $r->code, $r->name, $r->department, $r->unit, (string) $r->min_stock, (string) $r->stock));
    }

    private function row(int $itemId, string $code, string $name, ?string $department, string $unit, string $min, string $stock): array
    {
        return [
            'item_id' => $itemId,
            'code' => $code,
            'name' => $name,
            'department' => $department,
            'unit' => $unit,
            'stock' => Decimal::trim($stock),
            'min_stock' => Decimal::trim($min),
            'shortage' => Decimal::trim(bcsub($min, $stock, 4)),
        ];
    }
}