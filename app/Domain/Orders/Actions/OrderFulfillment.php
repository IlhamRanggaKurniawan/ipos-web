<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Inventory\StockLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pemenuhan pesanan secara bertahap (BR-09): satu pesanan dapat difakturkan beberapa kali. Setiap baris faktur menyebut
 * baris pesanannya; sisa jumlah dilacak di qty_done. DP dipakai berurutan (deposit_used) sebesar yang muat pada faktur;
 * faktur yang menuntaskan pesanan tidak boleh menyisakan DP.
 */
final class OrderFulfillment
{
    /** @return array{0: string, 1: string} [kunci tabel pesanan, tabel baris pesanan] */
    private static function tables(string $kind): array
    {
        return ["{$kind}_orders", "{$kind}_order_lines"];
    }

    /**
     * @param array<int, array{unit_id:int|string, qty:string, input:array}> $lines baris faktur hasil resolve (urut input)
     * @return array{deposit: string, map: array<int, int>, completes: bool}
     */
    public static function prepare(string $kind, Model $order, array $lines, string $docTotal): array
    {
        [, $lineTable] = self::tables($kind);
        $orderLines = DB::table($lineTable)->where('order_id', $order->id)->lockForUpdate()->get()->keyBy('id');
        $take = [];
        $map = [];

        foreach ($lines as $i => $l) {
            $olId = (int) ($l['input']['order_line_id'] ?? 0);

            if ($olId === 0) {
                continue; // baris tambahan di luar pesanan
            }

            $ol = $orderLines[$olId] ?? null;

            if (! $ol) {
                StockLedger::fail('Baris pesanan tidak ditemukan pada pesanan ini.', 'lines');
            }

            if ((int) $ol->item_id !== (int) $l['item_id'] || (int) $ol->unit_id !== (int) $l['unit_id']) {
                StockLedger::fail('Item dan satuan faktur harus sama dengan baris pesanan.', 'lines');
            }

            $take[$olId] = bcadd($take[$olId] ?? '0', $l['qty'], 4);
            $map[$i] = $olId;
        }

        $completes = true;

        foreach ($orderLines as $olId => $ol) {
            $left = bcsub($ol->qty, $ol->qty_done, 4);
            $use = $take[$olId] ?? '0';

            if (bccomp($use, $left, 4) > 0) {
                StockLedger::fail("Jumlah melebihi sisa pesanan (sisa {$left}).", 'lines');
            }

            if (bccomp($use, $left, 4) < 0) {
                $completes = false;
            }
        }

        $available = bcsub((string) (DB::table(str_replace('_orders', '_order_deposits', self::tables($kind)[0]))->where('order_id', $order->id)->sum('amount') ?: '0'), $order->deposit_used, 2);
        $deposit = bccomp($available, $docTotal, 2) > 0 ? $docTotal : $available;
        $rest = bcsub($available, $deposit, 2);

        if ($completes && bccomp($rest, '0', 2) > 0) {
            StockLedger::fail("Faktur ini menuntaskan pesanan tetapi DP masih tersisa {$rest}; tambah nilai faktur atau kurangi DP pada pesanan.", 'order_id');
        }

        return ['deposit' => $deposit, 'map' => $map, 'completes' => $completes];
    }

    /** Dipanggil setelah baris faktur dibuat. @param array<int, Model> $created baris faktur per indeks */
    public static function apply(string $kind, Model $order, array $prepared, array $created, array $lines): void
    {
        [$orderTable, $lineTable] = self::tables($kind);

        foreach ($prepared['map'] as $i => $olId) {
            DB::table($lineTable)->where('id', $olId)->update(['qty_done' => DB::raw('qty_done + '.(float) $lines[$i]['qty'])]);
            $created[$i]->forceFill(['order_line_id' => $olId])->save();
        }

        DB::table($orderTable)->where('id', $order->id)->update([
            'deposit_used' => DB::raw('deposit_used + '.$prepared['deposit']),
            'status' => $prepared['completes'] ? 'invoiced' : 'partial',
        ]);
    }

    /** Membalik pemenuhan oleh sebuah faktur (dipanggil sebelum baris faktur dihapus). */
    public static function release(string $kind, Model $doc, iterable $docLines): void
    {
        if (! $doc->order_id) {
            return;
        }

        [$orderTable, $lineTable] = self::tables($kind);

        foreach ($docLines as $l) {
            if ($l->order_line_id) {
                DB::table($lineTable)->where('id', $l->order_line_id)->update(['qty_done' => DB::raw('qty_done - '.(float) $l->qty)]);
            }
        }

        DB::table($orderTable)->where('id', $doc->order_id)->update(['deposit_used' => DB::raw('deposit_used - '.(float) $doc->deposit_applied)]);
        $any = DB::table($lineTable)->where('order_id', $doc->order_id)->where('qty_done', '>', 0)->exists();
        DB::table($orderTable)->where('id', $doc->order_id)->update(['status' => $any ? 'partial' : 'open']);
    }
}
