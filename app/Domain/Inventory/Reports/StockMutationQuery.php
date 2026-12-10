<?php

namespace App\Domain\Inventory\Reports;

use App\Domain\Inventory\Models\StockMovement;
use App\Support\Decimal;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Pagination\LengthAwarePaginator;

final class StockMutationQuery
{
    public function handle(string $from, string $to, ?int $departmentId, string $search): LengthAwarePaginator
    {
        $signed = "CASE WHEN stock_movements.direction = 'in' THEN stock_movements.qty_base ELSE -stock_movements.qty_base END";
        $opening = "COALESCE(SUM(CASE WHEN stock_movements.date < ? THEN {$signed} END), 0)";
        $in = "COALESCE(SUM(CASE WHEN stock_movements.date BETWEEN ? AND ? AND stock_movements.direction = 'in' THEN stock_movements.qty_base END), 0)";
        $out = "COALESCE(SUM(CASE WHEN stock_movements.date BETWEEN ? AND ? AND stock_movements.direction = 'out' THEN stock_movements.qty_base END), 0)";

        $balance = '(SELECT COALESCE(SUM(b.qty_base), 0) FROM stock_balances b WHERE b.company_id = ? AND b.item_id = stock_movements.item_id'
            .($departmentId !== null ? ' AND b.department_id = ?' : '').')';
        $balanceBindings = $departmentId !== null ? [CurrentCompany::id(), $departmentId] : [CurrentCompany::id()];

        return StockMovement::query()
            ->join('items', 'items.id', '=', 'stock_movements.item_id')
            ->join('units', 'units.id', '=', 'items.base_unit_id')
            ->when($departmentId !== null, fn ($q) => $q->where('stock_movements.department_id', $departmentId))
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('items.code', 'ilike', "%{$search}%")->orWhere('items.name', 'ilike', "%{$search}%")
            ))
            ->groupBy('stock_movements.item_id', 'items.code', 'items.name', 'units.name')
            ->select(['stock_movements.item_id', 'items.code', 'items.name', 'units.name as unit'])
            ->selectRaw("{$opening} AS opening", [$from])
            ->selectRaw("{$in} AS qty_in", [$from, $to])
            ->selectRaw("{$out} AS qty_out", [$from, $to])
            ->selectRaw("COALESCE(SUM(CASE WHEN stock_movements.date <= ? THEN {$signed} END), 0) AS closing", [$to])
            ->selectRaw("COALESCE(SUM({$signed}), 0) AS ledger_total")
            ->selectRaw("{$balance} AS balance_total", $balanceBindings)
            ->havingRaw("({$opening} <> 0 OR {$in} <> 0 OR {$out} <> 0)", [$from, $from, $to, $from, $to])
            ->orderBy('items.code')
            ->paginate(20)->withQueryString()
            ->through(function ($r) {
                $control = bcsub(Decimal::round((string) $r->ledger_total, 4), Decimal::round((string) $r->balance_total, 4), 4);

                return [
                    'item_id' => $r->item_id,
                    'code' => $r->code,
                    'name' => $r->name,
                    'unit' => $r->unit,
                    'opening' => Decimal::trim(Decimal::round((string) $r->opening, 4)),
                    'in' => Decimal::trim(Decimal::round((string) $r->qty_in, 4)),
                    'out' => Decimal::trim(Decimal::round((string) $r->qty_out, 4)),
                    'closing' => Decimal::trim(Decimal::round((string) $r->closing, 4)),
                    'control' => bccomp($control, '0', 4) === 0 ? '' : Decimal::trim($control),
                ];
            });
    }
}