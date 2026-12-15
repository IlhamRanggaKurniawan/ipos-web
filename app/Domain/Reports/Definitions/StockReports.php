<?php

namespace App\Domain\Reports\Definitions;

use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Reports\SourceDocuments;
use App\Domain\Reports\ReportResult;

final class StockReports
{
    private const SIGNED = "CASE WHEN m.direction = 'in' THEN m.qty_base ELSE -m.qty_base END";

    public static function definitions(): array
    {
        $g = 'Persediaan';
        $dept = Kit::select('department_id', 'Gudang/departemen', 'departments');
        $range = [Kit::from(), Kit::to()];

        return [
            'stock-position' => ['title' => 'Posisi Stok', 'group' => $g, 'filters' => [$dept, Kit::text()], 'run' => fn (array $f) => self::position($f)],
            'stock-card' => ['title' => 'Kartu Stok', 'group' => $g, 'filters' => [Kit::select('item_id', 'Item', 'items'), $dept, ...$range], 'run' => fn (array $f) => self::card($f)],
            'stock-in-out' => ['title' => 'Item Masuk/Keluar', 'group' => $g,
                'filters' => [...$range, $dept, ['key' => 'type', 'label' => 'Jenis', 'type' => 'select', 'values' => [['value' => 'in', 'label' => 'Masuk'], ['value' => 'out', 'label' => 'Keluar']]]],
                'run' => fn (array $f) => self::inOut($f)],
            'stock-transfers' => ['title' => 'Transfer Gudang', 'group' => $g, 'filters' => $range, 'run' => fn (array $f) => self::transfers($f)],
            'stock-mutation' => ['title' => 'Mutasi Stok', 'group' => $g, 'filters' => [...$range, $dept, Kit::text()], 'run' => fn (array $f) => self::mutation($f)],
            'stock-minimum' => ['title' => 'Stok Minimum', 'group' => $g, 'filters' => [$dept, Kit::text()], 'run' => fn (array $f) => self::minimum($f)],
        ];
    }

    private static function position(array $f): ReportResult
    {
        $c = Kit::company();
        $q = Kit::table('stock_balances', 'b', false)
            ->join('items as i', 'i.id', '=', 'b.item_id')
            ->join('departments as d', 'd.id', '=', 'b.department_id')
            ->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')
            ->where('b.qty_base', '<>', 0)
            ->when(! empty($f['department_id']), fn ($q) => $q->where('b.department_id', (int) $f['department_id']));
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name']);

        $rows = $q->orderBy('i.code')->orderBy('d.name')->limit(20000)
            ->selectRaw('i.code, i.name, d.name AS dept, u.name AS unit, b.qty_base AS qty')
            ->selectRaw('COALESCE((SELECT SUM(l.qty_remaining * l.unit_cost) FROM stock_layers l WHERE l.company_id = ? AND l.item_id = b.item_id AND l.department_id = b.department_id), 0) AS value', [$c])
            ->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'dept' => $r->dept, 'unit' => $r->unit, 'qty' => $r->qty, 'value' => \App\Support\Decimal::round((string) $r->value, 2)])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('dept', 'Gudang'), Kit::col('unit', 'Satuan dasar'),
            Kit::col('qty', 'Stok', 'qty'), Kit::col('value', 'Nilai persediaan (FIFO)', 'money', true),
        ], $rows, 'Posisi saat ini.');
    }

    private static function card(array $f): ReportResult
    {
        $cols = [
            Kit::col('date', 'Tanggal', 'date'), Kit::col('doc', 'Dokumen'), Kit::col('in', 'Masuk', 'qty'), Kit::col('out', 'Keluar', 'qty'),
            Kit::col('balance', 'Saldo', 'qty'), Kit::col('value', 'Nilai', 'money'),
        ];

        if (empty($f['item_id'])) {
            return new ReportResult($cols, [], 'Pilih item terlebih dahulu.');
        }

        [$from, $to] = Kit::range($f);
        $itemId = (int) $f['item_id'];
        $deptId = ! empty($f['department_id']) ? (int) $f['department_id'] : null;
        $scope = fn ($q) => $q->where('item_id', $itemId)->when($deptId, fn ($w) => $w->where('department_id', $deptId));

        $opening = $scope(StockMovement::query())->where('date', '<', $from)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN qty_base ELSE -qty_base END), 0) AS qty")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN value ELSE -value END), 0) AS val")->first();

        $movements = $scope(StockMovement::query())->whereBetween('date', [$from, $to])->orderBy('date')->orderBy('id')->limit(20000)->get();
        $labels = SourceDocuments::labels($movements);

        $qty = (string) $opening->qty;
        $rows = [['date' => $from, 'doc' => 'Saldo awal', 'in' => null, 'out' => null, 'balance' => $qty, 'value' => $opening->val]];

        foreach ($movements as $m) {
            $in = $m->direction === 'in';
            $qty = $in ? bcadd($qty, (string) $m->qty_base, 4) : bcsub($qty, (string) $m->qty_base, 4);
            $rows[] = [
                'date' => $m->date->toDateString(), 'doc' => $labels["{$m->source_type}:{$m->source_id}"] ?? $m->source_type,
                'in' => $in ? $m->qty_base : null, 'out' => $in ? null : $m->qty_base, 'balance' => $qty, 'value' => $in ? $m->value : '-'.$m->value,
            ];
        }

        return new ReportResult($cols, $rows, 'Satuan dasar; nilai bertanda minus untuk pengeluaran.');
    }

    private static function inOut(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('stock_adjustment_lines', 'l', false)
            ->join('stock_adjustments as a', 'a.id', '=', 'l.adjustment_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('units as u', 'u.id', '=', 'l.unit_id')
            ->leftJoin('departments as d', 'd.id', '=', 'a.department_id')
            ->whereNull('a.deleted_at')->whereBetween('a.date', [$from, $to])
            ->when(! empty($f['type']), fn ($q) => $q->where('a.type', $f['type']))
            ->when(! empty($f['department_id']), fn ($q) => $q->where('a.department_id', (int) $f['department_id']))
            ->orderBy('a.date')->orderBy('a.id')->orderBy('l.id')->limit(20000)
            ->get(['a.number', 'a.date', 'a.type', 'd.name as dept', 'i.code', 'i.name', 'l.qty', 'u.name as unit', 'l.qty_base', 'l.value'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'type' => $r->type === 'in' ? 'Masuk' : 'Keluar', 'dept' => $r->dept,
                'code' => $r->code, 'name' => $r->name, 'qty' => $r->qty, 'unit' => $r->unit, 'qty_base' => $r->qty_base, 'value' => $r->value,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('type', 'Jenis'), Kit::col('dept', 'Gudang'),
            Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('qty', 'Qty', 'qty'), Kit::col('unit', 'Satuan'),
            Kit::col('qty_base', 'Qty dasar', 'qty'), Kit::col('value', 'Nilai', 'money', true),
        ], $rows);
    }

    private static function transfers(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('stock_transfer_lines', 'l', false)
            ->join('stock_transfers as t', 't.id', '=', 'l.transfer_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('units as u', 'u.id', '=', 'l.unit_id')
            ->leftJoin('departments as df', 'df.id', '=', 't.from_department_id')
            ->leftJoin('departments as dt', 'dt.id', '=', 't.to_department_id')
            ->whereNull('t.deleted_at')->whereBetween('t.date', [$from, $to])
            ->orderBy('t.date')->orderBy('t.id')->orderBy('l.id')->limit(20000)
            ->get(['t.number', 't.date', 'df.name as from_dept', 'dt.name as to_dept', 'i.code', 'i.name', 'l.qty', 'u.name as unit', 'l.qty_base', 'l.value'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'from' => $r->from_dept, 'to' => $r->to_dept, 'code' => $r->code, 'name' => $r->name,
                'qty' => $r->qty, 'unit' => $r->unit, 'qty_base' => $r->qty_base, 'value' => $r->value,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('from', 'Dari'), Kit::col('to', 'Ke'), Kit::col('code', 'Kode'),
            Kit::col('name', 'Item'), Kit::col('qty', 'Qty', 'qty'), Kit::col('unit', 'Satuan'), Kit::col('qty_base', 'Qty dasar', 'qty'), Kit::col('value', 'Nilai', 'money', true),
        ], $rows);
    }

    private static function mutation(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $s = self::SIGNED;

        $q = Kit::table('stock_movements', 'm', false)
            ->join('items as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')
            ->when(! empty($f['department_id']), fn ($q) => $q->where('m.department_id', (int) $f['department_id']))
            ->where('m.date', '<=', $to);
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name']);

        $rows = $q->groupBy('i.id', 'i.code', 'i.name', 'u.name')->orderBy('i.code')->limit(20000)
            ->selectRaw('i.code, i.name, u.name AS unit')
            ->selectRaw("COALESCE(SUM(CASE WHEN m.date < ? THEN {$s} END), 0) AS opening", [$from])
            ->selectRaw("COALESCE(SUM(CASE WHEN m.date >= ? AND m.direction = 'in' THEN m.qty_base END), 0) AS qty_in", [$from])
            ->selectRaw("COALESCE(SUM(CASE WHEN m.date >= ? AND m.direction = 'out' THEN m.qty_base END), 0) AS qty_out", [$from])
            ->selectRaw("COALESCE(SUM({$s}), 0) AS closing")
            ->havingRaw("COALESCE(SUM(CASE WHEN m.date < ? THEN {$s} END), 0) <> 0 OR COALESCE(SUM(CASE WHEN m.date >= ? THEN m.qty_base END), 0) <> 0", [$from, $from])
            ->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'unit' => $r->unit, 'opening' => $r->opening, 'in' => $r->qty_in, 'out' => $r->qty_out, 'closing' => $r->closing])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('unit', 'Satuan dasar'), Kit::col('opening', 'Saldo awal', 'qty'),
            Kit::col('in', 'Masuk', 'qty'), Kit::col('out', 'Keluar', 'qty'), Kit::col('closing', 'Saldo akhir', 'qty'),
        ], $rows);
    }

    private static function minimum(array $f): ReportResult
    {
        $dept = ! empty($f['department_id']) ? (int) $f['department_id'] : null;
        $q = Kit::table('items', 'i')
            ->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')
            ->where('i.type', 'goods')->where('i.min_stock', '>', 0);
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name']);

        $stock = '(SELECT COALESCE(SUM(b.qty_base), 0) FROM stock_balances b WHERE b.company_id = i.company_id AND b.item_id = i.id'.($dept ? ' AND b.department_id = ?' : '').')';

        $rows = $q->whereRaw("{$stock} < i.min_stock", $dept ? [$dept] : [])
            ->orderBy('i.code')->limit(20000)
            ->selectRaw('i.code, i.name, u.name AS unit, i.min_stock')
            ->selectRaw("{$stock} AS stock", $dept ? [$dept] : [])
            ->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'unit' => $r->unit, 'min' => $r->min_stock, 'stock' => $r->stock, 'short' => bcsub((string) $r->min_stock, (string) $r->stock, 4)])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('unit', 'Satuan dasar'), Kit::col('min', 'Minimum', 'qty'),
            Kit::col('stock', 'Stok', 'qty'), Kit::col('short', 'Kekurangan', 'qty'),
        ], $rows);
    }
}
