<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\PeriodGuard;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Models\StockConsumption;
use App\Domain\Inventory\Models\StockLayer;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\StockLedger;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class ReverseStockMovement
{
    public function handle(StockMovement $movement, CarbonInterface|string|null $date = null): StockMovement
    {
        StockLedger::assertInTransaction('ReverseStockMovement');

        $date = $date === null ? now()->startOfDay() : Carbon::parse($date)->startOfDay();

        PeriodGuard::assertOpen($movement->date);
        PeriodGuard::assertOpen($date);

        $balance = StockLedger::lockBalance($movement->item_id, $movement->department_id);
        $original = StockMovement::query()->whereKey($movement->id)->lockForUpdate()->firstOrFail();

        if ($original->reversed_by !== null || $original->reversal_of_id !== null) {
            StockLedger::fail('Pergerakan stok ini sudah dibatalkan atau merupakan pembatalan.');
        }

        $reversal = $original->direction === 'in'
            ? $this->reverseIn($original, $balance, $date)
            : $this->reverseOut($original, $balance, $date);

        $original->forceFill(['reversed_by' => $reversal->id])->save();

        return $reversal;
    }

    /** Membatalkan stok masuk: hanya boleh bila lapisannya belum tersentuh sama sekali. */
    private function reverseIn(StockMovement $m, StockBalance $balance, CarbonInterface $date): StockMovement
    {
        $layer = StockLayer::query()->whereKey($m->layer_id)->lockForUpdate()->firstOrFail();

        if (bccomp($layer->qty_remaining, $layer->qty_in, 4) !== 0 || bccomp($balance->qty_base, $m->qty_base, 4) < 0) {
            StockLedger::fail('Stok masuk ini sudah terpakai (sebagian atau seluruhnya) sehingga tidak dapat diubah atau dibatalkan; stok akan menjadi negatif (BR-06).');
        }

        $layer->qty_remaining = '0';
        $layer->save();

        $balance->qty_base = bcsub($balance->qty_base, $m->qty_base, 4);
        $balance->save();

        return $this->record($m, 'out', $date);
    }

    /** Membatalkan stok keluar: mengembalikan qty ke lapisan asal, urutan FIFO tetap terjaga. */
    private function reverseOut(StockMovement $m, StockBalance $balance, CarbonInterface $date): StockMovement
    {
        foreach (StockConsumption::query()->where('movement_id', $m->id)->orderBy('id')->get() as $c) {
            $layer = StockLayer::query()->whereKey($c->layer_id)->lockForUpdate()->firstOrFail();
            $layer->qty_remaining = bcadd($layer->qty_remaining, $c->qty_base, 4);
            $layer->save();
        }

        $balance->qty_base = bcadd($balance->qty_base, $m->qty_base, 4);
        $balance->save();

        return $this->record($m, 'in', $date);
    }

    private function record(StockMovement $m, string $direction, CarbonInterface $date): StockMovement
    {
        return StockMovement::create([
            'item_id' => $m->item_id,
            'department_id' => $m->department_id,
            'date' => $date->toDateString(),
            'direction' => $direction,
            'qty_base' => $m->qty_base,
            'unit_cost' => $m->unit_cost,
            'value' => $m->value,
            'source_type' => $m->source_type,
            'source_id' => $m->source_id,
            'source_line_id' => $m->source_line_id,
            'layer_id' => $m->direction === 'in' ? $m->layer_id : null,
            'reversal_of_id' => $m->id,
            'created_by' => auth()->id(),
        ]);
    }
}