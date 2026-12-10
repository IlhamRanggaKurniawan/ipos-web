<?php

namespace App\Domain\Inventory\Reports;

use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Master\Models\Department;
use App\Support\Decimal;

final class StockCardQuery
{
    private const LIMIT = 2000;

    public function handle(int $itemId, ?int $departmentId, string $from, string $to): array
    {
        $base = fn () => StockMovement::query()
            ->where('item_id', $itemId)
            ->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId));

        $opening = $base()->where('date', '<', $from)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN qty_base ELSE -qty_base END), 0) AS qty")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN value ELSE -value END), 0) AS amount")
            ->first();

        $movements = $base()->whereBetween('date', [$from, $to])
            ->orderBy('date')->orderBy('id')->limit(self::LIMIT + 1)->get();

        $truncated = $movements->count() > self::LIMIT;
        $movements = $movements->take(self::LIMIT);

        $labels = SourceDocuments::labels($movements);
        $departments = $departmentId === null ? Department::withTrashed()->pluck('name', 'id') : collect();

        $qty = Decimal::round((string) $opening->qty, 4);
        $amount = Decimal::round((string) $opening->amount, 2);
        $openingQty = $qty;
        $openingAmount = $amount;

        $rows = $movements->map(function (StockMovement $m) use (&$qty, &$amount, $labels, $departments) {
            $in = $m->direction === 'in';
            $qty = $in ? bcadd($qty, $m->qty_base, 4) : bcsub($qty, $m->qty_base, 4);
            $amount = $in ? bcadd($amount, $m->value, 2) : bcsub($amount, $m->value, 2);

            return [
                'date' => $m->date->toDateString(),
                'document' => $labels["{$m->source_type}:{$m->source_id}"] ?? $m->source_type,
                'reversal' => $m->reversal_of_id !== null,
                'department' => $departments[$m->department_id] ?? null,
                'in' => $in ? Decimal::trim($m->qty_base) : '',
                'out' => $in ? '' : Decimal::trim($m->qty_base),
                'unit_cost' => Decimal::trim($m->unit_cost),
                'balance' => Decimal::trim($qty),
                'balance_value' => $amount,
            ];
        })->values()->all();

        return [
            'opening' => ['qty' => Decimal::trim($openingQty), 'value' => $openingAmount],
            'rows' => $rows,
            'closing' => ['qty' => Decimal::trim($qty), 'value' => $amount],
            'truncated' => $truncated,
        ];
    }
}