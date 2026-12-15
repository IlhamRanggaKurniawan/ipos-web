<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\PeriodGuard;
use App\Domain\Inventory\Models\StockLayer;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Inventory\StockLedger;
use App\Support\Decimal;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use LogicException;

final class ConsumeStockFifo
{
    public function handle(
        int $itemId,
        int $departmentId,
        CarbonInterface|string $date,
        string $qtyBase,
        string $sourceType,
        int $sourceId,
        ?int $sourceLineId = null,
        ?int $preferLayerId = null,
    ): StockMovement {
        StockLedger::assertInTransaction('ConsumeStockFifo');
        $item = StockLedger::assertStockItem($itemId, $departmentId);
        SerialLedger::assertSourceAllowed($itemId, $sourceType);

        $date = Carbon::parse($date)->startOfDay();
        PeriodGuard::assertOpen($date);
        $qty = Decimal::round($qtyBase, 4);

        if (bccomp($qty, '0', 4) <= 0) {
            StockLedger::fail('Kuantitas keluar harus lebih dari 0.', 'qty');
        }

        $balance = StockLedger::lockBalance($itemId, $departmentId);

        if (bccomp($balance->qty_base, $qty, 4) < 0) { // BR-06
            StockLedger::fail(sprintf(
                'Stok %s tidak cukup: tersedia %s, diminta %s.',
                $item->code,
                Decimal::trim($balance->qty_base),
                Decimal::trim($qty),
            ));
        }

        $layers = StockLayer::query()
            ->where('item_id', $itemId)->where('department_id', $departmentId)->where('qty_remaining', '>', 0)
            ->when($preferLayerId !== null, fn ($q) => $q->orderByRaw('(id = ?) desc', [$preferLayerId]))
            ->orderBy('received_at')->orderBy('id')
            ->lockForUpdate()->get();

        $need = $qty;
        $total = '0.00';
        $taken = [];

        foreach ($layers as $layer) {
            if (bccomp($need, '0', 4) <= 0) {
                break;
            }

            $take = bccomp($layer->qty_remaining, $need, 4) <= 0 ? $layer->qty_remaining : $need;
            $value = Decimal::mul($take, $layer->unit_cost, 2);

            $layer->qty_remaining = bcsub($layer->qty_remaining, $take, 4);
            $layer->save();

            $taken[] = ['layer_id' => $layer->id, 'qty_base' => $take, 'unit_cost' => $layer->unit_cost, 'value' => $value];
            $total = bcadd($total, $value, 2);
            $need = bcsub($need, $take, 4);
        }

        if (bccomp($need, '0', 4) > 0) {
            throw new LogicException('Lapisan stok tidak konsisten dengan saldo (BR-05/BR-06).');
        }

        $balance->qty_base = bcsub($balance->qty_base, $qty, 4);
        $balance->save();

        $movement = StockMovement::create([
            'item_id' => $itemId,
            'department_id' => $departmentId,
            'date' => $date->toDateString(),
            'direction' => 'out',
            'qty_base' => $qty,
            'unit_cost' => Decimal::round(bcdiv($total, $qty, 8), 4),
            'value' => $total,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_line_id' => $sourceLineId,
            'created_by' => auth()->id(),
        ]);

        $movement->consumptions()->createMany($taken);

        return $movement;
    }
}