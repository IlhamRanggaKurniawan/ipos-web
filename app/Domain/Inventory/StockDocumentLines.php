<?php

namespace App\Domain\Inventory;

use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Support\Decimal;

final class StockDocumentLines
{
    /**
     * @param array<int, array{item_id:int|string, unit_id:int|string, qty:string|int|float}> $lines
     * @return array<int, array<string, mixed>> diurutkan menurut item_id naik (urutan input dipertahankan per item)
     */
    public static function resolve(array $lines, bool $allowZero = false, bool $unique = true): array
    {
        if ($lines === []) {
            StockLedger::fail('Dokumen wajib memiliki minimal satu baris.', 'lines');
        }

        $out = [];
        $seen = [];

        foreach ($lines as $l) {
            $itemId = (int) $l['item_id'];

            if ($unique && isset($seen[$itemId])) {
                StockLedger::fail('Item yang sama tidak boleh muncul dua kali; gabungkan barisnya.', 'lines');
            }

            $seen[$itemId] = true;
            $item = Item::query()->find($itemId);

            if (! $item || ! $item->hasStock()) {
                StockLedger::fail('Hanya item bertipe Barang yang dapat dimasukkan ke dokumen stok (BR-04).', 'lines');
            }

            $unit = ItemUnit::query()->where('item_id', $itemId)->where('unit_id', (int) $l['unit_id'])->first();

            if (! $unit) {
                StockLedger::fail("Satuan tidak terdaftar pada item {$item->code}.", 'lines');
            }

            $qty = Decimal::round((string) $l['qty'], 4);
            $sign = bccomp($qty, '0', 4);

            if ($sign < 0 || ($sign === 0 && ! $allowZero)) {
                StockLedger::fail("Jumlah item {$item->code} harus lebih dari 0.", 'lines');
            }

            $out[] = [
                'item' => $item,
                'item_id' => $itemId,
                'unit_id' => $unit->unit_id,
                'qty' => $qty,
                'qty_base' => Decimal::mul($qty, $unit->conversion, 4), // BR-01
                'conversion' => $unit->conversion,
                'unit_cost' => $l['unit_cost'] ?? null,
                'input' => $l,
            ];
        }

        usort($out, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);

        return $out;
    }
}