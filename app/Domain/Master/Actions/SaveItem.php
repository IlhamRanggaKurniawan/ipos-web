<?php

namespace App\Domain\Master\Actions;

use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemAssemblyComponent;
use App\Domain\Master\Models\ItemLevelPrice;
use App\Domain\Master\Models\ItemPriceTier;
use App\Domain\Master\Models\ItemUnit;
use App\Support\Decimal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveItem
{
    public function handle(array $data, ?Item $item = null): Item
    {
        $data = $this->normalize($data, $item);

        return DB::transaction(function () use ($data, $item) {
            $item ??= new Item;

            $item->fill(Arr::only($data, [
                'code', 'name', 'type', 'category_id', 'brand_id', 'base_unit_id', 'cost_price', 'sell_status',
                'price_mode', 'disc1', 'disc2', 'disc3', 'min_stock', 'track_serial',
            ]))->save();

            $this->syncUnits($item, $data['units']);
            $this->replaceChildren(ItemPriceTier::class, 'item_id', $item->id, ['unit_id', 'up_to_qty', 'price'], $data['tiers']);
            $this->replaceChildren(ItemLevelPrice::class, 'item_id', $item->id, ['unit_id', 'level', 'price'], $data['level_prices']);
            $this->replaceChildren(ItemAssemblyComponent::class, 'assembly_item_id', $item->id, ['component_item_id', 'unit_id', 'qty'], $data['components']);

            return $item;
        });
    }

    private function normalize(array $d, ?Item $item): array
    {
        $base = (int) $d['base_unit_id'];

        if ($item && $item->type === 'goods' && $d['type'] !== 'goods' && $item->isInUse()) {
            $this->fail('type', 'Tipe tidak dapat diubah dari Barang karena item sudah dipakai (komponen rakitan atau pergerakan stok).');
        }

        if ($item && (int) $item->base_unit_id !== $base && StockMovement::query()->where('item_id', $item->id)->exists()) {
            $this->fail('units', 'Satuan dasar tidak dapat diubah karena item sudah memiliki pergerakan stok.');
        }

        if ($item && $item->track_serial !== ($d['type'] === 'goods' && ! empty($d['track_serial'])) && StockMovement::query()->where('item_id', $item->id)->exists()) {
            $this->fail('track_serial', 'Pelacakan serial tidak dapat diubah karena item sudah memiliki pergerakan stok.');
        }

        foreach (['cost_price', 'disc1', 'disc2', 'disc3', 'min_stock'] as $k) {
            $d[$k] = $d[$k] ?? 0;
        }

        if ($d['type'] !== 'goods') { // BR-04: selain barang tidak punya stok
            $d['min_stock'] = 0;
        }
        $d['track_serial'] = $d['type'] === 'goods' && ! empty($d['track_serial']);

        $units = $this->units($d['units'] ?? [], $base, $item);
        [$tiers, $levels] = $this->prices($d['price_mode'], $units, $base, $d['tiers'] ?? [], $d['level_prices'] ?? []);

        $d['units'] = $units;
        $d['tiers'] = $tiers;
        $d['level_prices'] = $levels;
        $d['components'] = $this->components($d['type'], $d['components'] ?? [], $item);

        return $d;
    }

    /** BR-01: satuan dasar selalu konversi 1; tiap satuan unik per item. Hasil diindeks per unit_id. */
    private function units(array $input, int $base, ?Item $item): array
    {
        $rows = [];

        foreach ($input as $r) {
            $uid = (int) $r['unit_id'];

            if (isset($rows[$uid])) {
                $this->fail('units', 'Satuan tidak boleh duplikat dalam satu item.');
            }

            $barcode = trim((string) ($r['barcode'] ?? ''));

            $rows[$uid] = [
                'unit_id' => $uid,
                'conversion' => $uid === $base ? '1' : (string) $r['conversion'],
                'barcode' => $barcode !== '' ? $barcode : null,
                'cost_price' => $r['cost_price'] ?? null,
                'sell_price' => $r['sell_price'] ?? null,
            ];
        }

        if (! isset($rows[$base])) {
            $rows = [$base => ['unit_id' => $base, 'conversion' => '1', 'barcode' => null, 'cost_price' => null, 'sell_price' => null]] + $rows;
        }

        $barcodes = array_values(array_filter(array_column($rows, 'barcode')));

        if (count($barcodes) !== count(array_unique($barcodes))) {
            $this->fail('units', 'Barcode tidak boleh sama antar satuan.');
        }

        if ($barcodes !== [] && ItemUnit::query()->whereIn('barcode', $barcodes)
            ->when($item, fn ($q) => $q->where('item_id', '<>', $item->id))->exists()) {
            $this->fail('units', 'Barcode sudah dipakai item lain.');
        }

        return $rows;
    }

    /** BR-02: validasi per mode harga; data mode lain dikosongkan. */
    private function prices(string $mode, array &$units, int $base, array $tiers, array $levels): array
    {
        $unitIds = array_keys($units);

        switch ($mode) {
            case 'single': // satu harga di satuan dasar; satuan lain = harga x konversi
                if (($units[$base]['sell_price'] ?? null) === null) {
                    $this->fail('units', 'Harga jual satuan dasar wajib diisi.');
                }
                foreach ($unitIds as $uid) {
                    if ($uid !== $base) {
                        $units[$uid]['sell_price'] = null;
                    }
                }

                return [[], []];

            case 'unit': // harga ditentukan per satuan
                foreach ($units as $r) {
                    if ($r['sell_price'] === null) {
                        $this->fail('units', 'Harga jual wajib diisi untuk setiap satuan.');
                    }
                }

                return [[], []];

            case 'qty_tier':
                foreach ($unitIds as $uid) {
                    $units[$uid]['sell_price'] = null;
                }

                return [$this->tiers($unitIds, $tiers), []];

            default: // level
                foreach ($unitIds as $uid) {
                    $units[$uid]['sell_price'] = null;
                }

                return [[], $this->levels($unitIds, $levels)];
        }
    }

    /** Tiap satuan: minimal satu tangga, tepat satu tangga "ke atas" (batas kosong), batas tidak kembar. */
    private function tiers(array $unitIds, array $input): array
    {
        $byUnit = [];

        foreach ($input as $t) {
            $uid = (int) $t['unit_id'];

            if (! in_array($uid, $unitIds, true)) {
                $this->fail('tiers', 'Tangga harga menunjuk satuan yang tidak ada pada item.');
            }

            $byUnit[$uid][] = [
                'unit_id' => $uid,
                'up_to_qty' => ($t['up_to_qty'] ?? null) === null ? null : (string) $t['up_to_qty'],
                'price' => (string) $t['price'],
            ];
        }

        $out = [];

        foreach ($unitIds as $uid) {
            $list = $byUnit[$uid] ?? [];

            if ($list === []) {
                $this->fail('tiers', 'Setiap satuan wajib punya minimal satu tangga harga.');
            }

            if (count(array_filter($list, fn ($t) => $t['up_to_qty'] === null)) !== 1) {
                $this->fail('tiers', 'Setiap satuan wajib punya tepat satu tangga "ke atas" (batas dikosongkan).');
            }

            $limits = array_map(fn ($t) => Decimal::round($t['up_to_qty'], 4), array_filter($list, fn ($t) => $t['up_to_qty'] !== null));

            if (count($limits) !== count(array_unique($limits))) {
                $this->fail('tiers', 'Batas jumlah pada tangga harga tidak boleh sama.');
            }

            array_push($out, ...$list);
        }

        return $out;
    }

    /** Tiap satuan wajib punya level 1 (cadangan bila level pelanggan tidak punya harga). */
    private function levels(array $unitIds, array $input): array
    {
        $seen = [];
        $out = [];

        foreach ($input as $l) {
            $uid = (int) $l['unit_id'];
            $lvl = (int) $l['level'];

            if (! in_array($uid, $unitIds, true)) {
                $this->fail('level_prices', 'Harga level menunjuk satuan yang tidak ada pada item.');
            }

            if (isset($seen["{$uid}-{$lvl}"])) {
                $this->fail('level_prices', 'Level tidak boleh duplikat pada satu satuan.');
            }

            $seen["{$uid}-{$lvl}"] = true;
            $out[] = ['unit_id' => $uid, 'level' => $lvl, 'price' => (string) $l['price']];
        }

        foreach ($unitIds as $uid) {
            if (! isset($seen["{$uid}-1"])) {
                $this->fail('level_prices', 'Setiap satuan wajib punya harga level 1.');
            }
        }

        return $out;
    }

    /** BR-04: rakitan wajib punya komponen berupa barang (goods); bukan dirinya sendiri. */
    private function components(string $type, array $input, ?Item $item): array
    {
        if ($type !== 'assembly') {
            return [];
        }

        if ($input === []) {
            $this->fail('components', 'Item rakitan wajib punya minimal satu komponen.');
        }

        $ids = array_map(fn ($c) => (int) $c['component_item_id'], $input);

        if (count($ids) !== count(array_unique($ids))) {
            $this->fail('components', 'Komponen tidak boleh duplikat.');
        }

        if ($item && in_array($item->id, $ids, true)) {
            $this->fail('components', 'Rakitan tidak boleh menjadi komponen dirinya sendiri.');
        }

        if (Item::query()->whereIn('id', $ids)->where('type', 'goods')->count() !== count($ids)) {
            $this->fail('components', 'Semua komponen harus bertipe Barang.');
        }

        $out = [];

        foreach ($input as $c) {
            $registered = ItemUnit::query()
                ->where('item_id', $c['component_item_id'])->where('unit_id', $c['unit_id'])->exists();

            if (! $registered) {
                $this->fail('components', 'Satuan komponen tidak terdaftar pada item komponen.');
            }

            $out[] = [
                'component_item_id' => (int) $c['component_item_id'],
                'unit_id' => (int) $c['unit_id'],
                'qty' => (string) $c['qty'],
            ];
        }

        return $out;
    }

    private function syncUnits(Item $item, array $rows): void
    {
        $existing = ItemUnit::query()->where('item_id', $item->id)->get()->keyBy('unit_id');

        foreach ($rows as $row) {
            $unit = $existing->get($row['unit_id']) ?? new ItemUnit(['item_id' => $item->id, 'unit_id' => $row['unit_id']]);
            $unit->fill(Arr::only($row, ['conversion', 'barcode', 'cost_price', 'sell_price']))->save();
        }

        $existing->reject(fn ($u) => isset($rows[$u->unit_id]))->each(function ($u) {
            $u->delete();
        });
    }

    /** Ganti baris anak hanya bila isinya berubah, supaya audit_logs tidak penuh noise. */
    private function replaceChildren(string $model, string $fk, int $parentId, array $keys, array $rows): void
    {
        $sig = fn (array $r) => json_encode(array_map(
            fn ($k) => is_numeric($r[$k] ?? null) ? Decimal::round((string) $r[$k], 4) : ($r[$k] ?? null),
            $keys
        ));

        $existing = $model::query()->where($fk, $parentId)->get();

        $old = $existing->map(fn ($m) => $sig(collect($keys)->mapWithKeys(fn ($k) => [$k => $m->getAttribute($k)])->all()))
            ->sort()->values()->all();
        $new = collect($rows)->map($sig)->sort()->values()->all();

        if ($old === $new) {
            return;
        }

        $existing->each(function ($m) {
            $m->delete();
        });

        foreach ($rows as $row) {
            $model::create($row + [$fk => $parentId]);
        }
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
