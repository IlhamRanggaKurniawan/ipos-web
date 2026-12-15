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

final class ReceiveStock
{
    public function handle(
        int $itemId,
        int $departmentId,
        CarbonInterface|string $date,
        string $qtyBase,
        string $unitCost,
        string $sourceType,
        int $sourceId,
        ?int $sourceLineId = null,
        CarbonInterface|string|null $receivedAt = null
    ): StockMovement {
        StockLedger::assertInTransaction('ReceiveStock');
        StockLedger::assertStockItem($itemId, $departmentId);
        SerialLedger::assertSourceAllowed($itemId, $sourceType);

        $date = Carbon::parse($date)->startOfDay();
        PeriodGuard::assertOpen($date);
        $qty = Decimal::round($qtyBase, 4);
        $cost = Decimal::round($unitCost, 4);

        if (bccomp($qty, '0', 4) <= 0) {
            StockLedger::fail('Kuantitas masuk harus lebih dari 0.', 'qty');
        }

        if (bccomp($cost, '0', 4) < 0) {
            StockLedger::fail('Harga pokok tidak boleh negatif.', 'unit_cost');
        }

        $balance = StockLedger::lockBalance($itemId, $departmentId);

        $layer = StockLayer::create([
            'item_id' => $itemId,
            'department_id' => $departmentId,
            'received_at' => ($receivedAt === null ? $date : Carbon::parse($receivedAt))->toDateString(),
            'qty_in' => $qty,
            'qty_remaining' => $qty,
            'unit_cost' => $cost,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);

        $balance->qty_base = bcadd($balance->qty_base, $qty, 4);
        $balance->save();

        return StockMovement::create([
            'item_id' => $itemId,
            'department_id' => $departmentId,
            'date' => $date->toDateString(),
            'direction' => 'in',
            'qty_base' => $qty,
            'unit_cost' => $cost,
            'value' => Decimal::mul($qty, $cost, 2),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_line_id' => $sourceLineId,
            'layer_id' => $layer->id,
            'created_by' => auth()->id(),
        ]);
    }
}