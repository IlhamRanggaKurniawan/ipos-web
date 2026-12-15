<?php

namespace App\Domain\Inventory;

use App\Domain\Inventory\Models\ItemSerial;
use App\Domain\Inventory\Models\ItemSerialEvent;
use App\Domain\Master\Models\Item;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Buku serial per item (multi serial, P3). Item ber-serial hanya boleh bergerak lewat pembelian, penjualan/kasir,
 * retur jual, dan retur beli; tiap gerakan wajib menyebut serialnya satu per satu (jumlah dasar = jumlah serial).
 * Riwayat disimpan sebagai peristiwa; pembatalan dokumen membalik peristiwa terakhir saja.
 */
final class SerialLedger
{
    public const SOURCES = ['purchase', 'sale', 'sale_return', 'purchase_return'];

    public static function tracks(int $itemId): bool
    {
        return (bool) Item::query()->whereKey($itemId)->value('track_serial');
    }

    /** Dipanggil ReceiveStock/ConsumeStockFifo: dokumen lain belum mendukung serial. */
    public static function assertSourceAllowed(int $itemId, string $sourceType): void
    {
        if (in_array($sourceType, self::SOURCES, true) || ! self::tracks($itemId)) {
            return;
        }

        $item = Item::query()->find($itemId, ['code']);
        StockLedger::fail("Item {$item->code} memakai serial; hanya pembelian, penjualan, dan retur yang mendukungnya (bukan {$sourceType}).", 'lines');
    }

    /** @return array<int, string> */
    public static function normalize(mixed $input): array
    {
        $list = is_string($input) ? preg_split('/[\r\n,;]+/', $input) : (array) $input;
        $out = [];

        foreach ($list as $s) {
            $s = trim((string) $s);

            if ($s !== '') {
                $out[] = $s;
            }
        }

        return $out;
    }

    private static function check(int $itemId, array $serials, string $qtyBase): array
    {
        $item = Item::query()->find($itemId, ['code']);

        if (bccomp($qtyBase, Decimal::round($qtyBase, 0), 4) !== 0) {
            StockLedger::fail("Item {$item->code} ber-serial: jumlah satuan dasar harus bilangan bulat.", 'lines');
        }

        $serials = self::normalize($serials);

        if (count($serials) !== (int) $qtyBase) {
            StockLedger::fail("Item {$item->code}: butuh ".(int) $qtyBase.' nomor serial, terisi '.count($serials).'.', 'lines');
        }

        if (count($serials) !== count(array_unique(array_map('mb_strtolower', $serials)))) {
            StockLedger::fail("Item {$item->code}: nomor serial tidak boleh ganda.", 'lines');
        }

        return $serials;
    }

    private static function event(ItemSerial $s, string $type, string $src, int $srcId, ?int $lineId, int $deptId): void
    {
        ItemSerialEvent::create(['serial_id' => $s->id, 'type' => $type, 'source_type' => $src, 'source_id' => $srcId, 'line_id' => $lineId, 'department_id' => $deptId]);
    }

    /** @return \Illuminate\Support\Collection<int, ItemSerial> terkunci, berindeks serial huruf kecil */
    private static function lock(int $itemId, array $serials)
    {
        return ItemSerial::query()->where('item_id', $itemId)->whereIn(DB::raw('lower(serial)'), array_map('mb_strtolower', $serials))
            ->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($s) => mb_strtolower($s->serial));
    }

    public static function receive(int $itemId, int $deptId, mixed $serials, string $qtyBase, string $src, int $srcId, ?int $lineId): void
    {
        StockLedger::assertInTransaction('SerialLedger');
        $serials = self::check($itemId, (array) $serials, $qtyBase);
        $exists = self::lock($itemId, $serials);

        if ($exists->isNotEmpty()) {
            StockLedger::fail('Nomor serial sudah terdaftar: '.$exists->pluck('serial')->take(5)->implode(', ').'.', 'lines');
        }

        foreach ($serials as $sn) {
            $s = ItemSerial::create(['item_id' => $itemId, 'serial' => $sn, 'department_id' => $deptId, 'status' => 'in_stock']);
            self::event($s, 'receive', $src, $srcId, $lineId, $deptId);
        }
    }

    public static function issue(int $itemId, int $deptId, mixed $serials, string $qtyBase, string $src, int $srcId, ?int $lineId): void
    {
        StockLedger::assertInTransaction('SerialLedger');
        $serials = self::check($itemId, (array) $serials, $qtyBase);
        $rows = self::lock($itemId, $serials);
        $bad = array_filter($serials, fn ($sn) => ! ($rows[mb_strtolower($sn)] ?? null) || $rows[mb_strtolower($sn)]->status !== 'in_stock' || (int) $rows[mb_strtolower($sn)]->department_id !== $deptId);

        if ($bad) {
            StockLedger::fail('Serial tidak tersedia di gudang ini: '.implode(', ', array_slice($bad, 0, 5)).'.', 'lines');
        }

        foreach ($serials as $sn) {
            $s = $rows[mb_strtolower($sn)];
            $s->update(['status' => 'sold']);
            self::event($s, 'issue', $src, $srcId, $lineId, $deptId);
        }
    }

    /** Retur jual: serial harus berasal dari penjualan asal. */
    public static function returnIn(int $itemId, int $deptId, mixed $serials, string $qtyBase, string $src, int $srcId, ?int $lineId, int $saleId, ?int $saleLineId = null): void
    {
        StockLedger::assertInTransaction('SerialLedger');
        $serials = self::check($itemId, (array) $serials, $qtyBase);
        $rows = self::lock($itemId, $serials);
        $bad = [];

        foreach ($serials as $sn) {
            $s = $rows[mb_strtolower($sn)] ?? null;
            $last = $s ? ItemSerialEvent::query()->where('serial_id', $s->id)->orderByDesc('id')->first() : null;

            if (! $s || $s->status !== 'sold' || ! $last || $last->type !== 'issue' || $last->source_type !== 'sale' || (int) $last->source_id !== $saleId
                || ($saleLineId !== null && (int) $last->line_id !== $saleLineId)) {
                $bad[] = $sn;
            }
        }

        if ($bad) {
            StockLedger::fail('Serial bukan dari penjualan asal atau sudah diretur: '.implode(', ', array_slice($bad, 0, 5)).'.', 'lines');
        }

        foreach ($serials as $sn) {
            $s = $rows[mb_strtolower($sn)];
            $s->update(['status' => 'in_stock', 'department_id' => $deptId]);
            self::event($s, 'return_in', $src, $srcId, $lineId, $deptId);
        }
    }

    public static function returnOut(int $itemId, int $deptId, mixed $serials, string $qtyBase, string $src, int $srcId, ?int $lineId): void
    {
        StockLedger::assertInTransaction('SerialLedger');
        $serials = self::check($itemId, (array) $serials, $qtyBase);
        $rows = self::lock($itemId, $serials);
        $bad = array_filter($serials, fn ($sn) => ! ($rows[mb_strtolower($sn)] ?? null) || $rows[mb_strtolower($sn)]->status !== 'in_stock' || (int) $rows[mb_strtolower($sn)]->department_id !== $deptId);

        if ($bad) {
            StockLedger::fail('Serial tidak tersedia di gudang ini: '.implode(', ', array_slice($bad, 0, 5)).'.', 'lines');
        }

        foreach ($serials as $sn) {
            $s = $rows[mb_strtolower($sn)];
            $s->update(['status' => 'returned']);
            self::event($s, 'return_out', $src, $srcId, $lineId, $deptId);
        }
    }

    /** Serial yang tercatat pada sebuah dokumen: [line_id => [serial...]] (line_id null dikelompokkan per item: "i{item_id}"). */
    public static function forSource(string $src, int $srcId, ?string $type = null): array
    {
        $rows = DB::table('item_serial_events as e')->join('item_serials as s', 's.id', '=', 'e.serial_id')
            ->where('e.company_id', \App\Support\Tenancy\CurrentCompany::id())
            ->where('e.source_type', $src)->where('e.source_id', $srcId)->when($type, fn ($q) => $q->where('e.type', $type))
            ->orderBy('e.id')->get(['e.line_id', 's.item_id', 's.serial']);
        $out = [];

        foreach ($rows as $r) {
            $out[$r->line_id !== null ? (string) $r->line_id : 'i'.$r->item_id][] = $r->serial;
        }

        return $out;
    }

    /** Serial tersedia di sebuah gudang (untuk pilihan di form jual/retur beli). */
    public static function available(int $itemId, int $deptId, string $q = '', int $limit = 300): array
    {
        return ItemSerial::query()->where('item_id', $itemId)->where('department_id', $deptId)->where('status', 'in_stock')
            ->when($q !== '', fn ($w) => $w->where('serial', 'ilike', "%{$q}%"))->orderBy('serial')->limit($limit)->pluck('serial')->all();
    }

    /** Membalik semua peristiwa serial suatu dokumen; ditolak bila serialnya sudah punya peristiwa yang lebih baru. */
    public static function unpost(string $src, int $srcId): void
    {
        $events = ItemSerialEvent::query()->where('source_type', $src)->where('source_id', $srcId)->orderByDesc('id')->get();

        foreach ($events as $e) {
            $s = ItemSerial::query()->lockForUpdate()->find($e->serial_id);
            $latest = ItemSerialEvent::query()->where('serial_id', $e->serial_id)->max('id');

            if ((int) $latest !== (int) $e->id) {
                StockLedger::fail("Serial {$s->serial} sudah dipakai transaksi lain; batalkan transaksi tersebut terlebih dahulu.", 'lines');
            }

            if ($e->type === 'receive') {
                $e->delete();
                $s->delete();
                continue;
            }

            $s->update(['status' => ['issue' => 'in_stock', 'return_in' => 'sold', 'return_out' => 'in_stock'][$e->type]]);
            $e->delete();
        }
    }
}
