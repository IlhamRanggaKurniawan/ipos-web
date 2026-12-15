<?php

namespace App\Domain\Sales;

use App\Domain\Inventory\StockLedger;
use App\Domain\Master\Actions\ResolveSellPrice;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Support\Decimal;

final class SaleLines
{
    /**
     * Harga dan diskon yang tidak dikirim diambil dari master item (BR-02, BR-03); yang dikirim dianggap perubahan manual.
     *
     * @return array<int, array<string, mixed>> urutan input dipertahankan
     */
    public static function resolve(array $lines, int $level): array
    {
        if ($lines === []) {
            StockLedger::fail('Penjualan wajib memiliki minimal satu baris.', 'lines');
        }

        $resolver = app(ResolveSellPrice::class);
        $out = [];

        foreach ($lines as $l) {
            $item = Item::query()->find((int) $l['item_id']);

            if (! $item) {
                StockLedger::fail('Item tidak ditemukan pada perusahaan ini.', 'lines');
            }

            if ($item->sell_status !== 'active') {
                StockLedger::fail("Item {$item->code} berstatus tidak dijual.", 'lines');
            }

            $unit = ItemUnit::query()->where('item_id', $item->id)->where('unit_id', (int) $l['unit_id'])->first();

            if (! $unit) {
                StockLedger::fail("Satuan tidak terdaftar pada item {$item->code}.", 'lines');
            }

            $qty = Decimal::round((string) $l['qty'], 4);

            if (bccomp($qty, '0', 4) <= 0) {
                StockLedger::fail("Jumlah item {$item->code} harus lebih dari 0.", 'lines');
            }

            $has = fn (string $key) => isset($l[$key]) && $l[$key] !== '';

            $out[] = [
                'item' => $item,
                'item_id' => $item->id,
                'unit_id' => $unit->unit_id,
                'qty' => $qty,
                'qty_base' => Decimal::mul($qty, $unit->conversion, 4),
                'input' => [
                    'price' => $has('price') ? (string) $l['price'] : $resolver->handle($item, $unit->unit_id, $qty, $level),
                    'disc1' => $has('disc1') ? (string) $l['disc1'] : $item->disc1,
                    'disc2' => $has('disc2') ? (string) $l['disc2'] : $item->disc2,
                    'disc3' => $has('disc3') ? (string) $l['disc3'] : $item->disc3,
                    'line_discount' => $has('line_discount') ? (string) $l['line_discount'] : '0',
                    'serials' => (array) ($l['serials'] ?? []),
                    'order_line_id' => $l['order_line_id'] ?? null,
                ],
            ];
        }

        return $out;
    }
}