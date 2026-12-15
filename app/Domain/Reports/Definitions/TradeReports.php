<?php

namespace App\Domain\Reports\Definitions;

use App\Domain\Reports\ReportResult;

final class TradeReports
{
    public static function definitions(): array
    {
        $range = [Kit::from(), Kit::to()];

        return [
            'purchases' => ['title' => 'Laporan Pembelian', 'group' => 'Pembelian',
                'filters' => [...$range, Kit::select('supplier_id', 'Supplier', 'suppliers'), Kit::select('department_id', 'Departemen', 'departments')],
                'run' => fn (array $f) => self::purchases($f)],
            'purchase-returns' => ['title' => 'Laporan Retur Beli', 'group' => 'Pembelian',
                'filters' => [...$range, Kit::select('supplier_id', 'Supplier', 'suppliers')],
                'run' => fn (array $f) => self::purchaseReturns($f)],
            'sales' => ['title' => 'Laporan Penjualan', 'group' => 'Penjualan',
                'filters' => [...$range, Kit::select('customer_id', 'Pelanggan', 'customers'), Kit::select('department_id', 'Departemen', 'departments')],
                'run' => fn (array $f) => self::sales($f)],
            'sale-returns' => ['title' => 'Laporan Retur Jual', 'group' => 'Penjualan',
                'filters' => [...$range, Kit::select('customer_id', 'Pelanggan', 'customers')],
                'run' => fn (array $f) => self::saleReturns($f)],
            'sales-by-item' => ['title' => 'Penjualan per Item', 'group' => 'Penjualan',
                'filters' => [...$range, Kit::select('customer_id', 'Pelanggan', 'customers'), Kit::select('department_id', 'Departemen', 'departments'), Kit::text()],
                'run' => fn (array $f) => self::salesByItem($f)],
        ];
    }

    private static function purchases(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('purchases', 'p')
            ->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->leftJoin('departments as d', 'd.id', '=', 'p.department_id')
            ->whereBetween('p.date', [$from, $to])
            ->when(! empty($f['supplier_id']), fn ($q) => $q->where('p.supplier_id', (int) $f['supplier_id']))
            ->when(! empty($f['department_id']), fn ($q) => $q->where('p.department_id', (int) $f['department_id']))
            ->orderBy('p.date')->orderBy('p.id')->limit(20000)
            ->get(['p.number', 'p.date', 's.name as supplier', 'd.name as dept', 'p.supplier_invoice', 'p.payment_method', 'p.subtotal', 'p.discount', 'p.total'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'supplier' => $r->supplier, 'dept' => $r->dept, 'invoice' => $r->supplier_invoice,
                'method' => ['cash' => 'Tunai', 'credit' => 'Kredit', 'debit' => 'Kartu debit', 'credit_card' => 'Kartu kredit'][$r->payment_method] ?? (string) $r->payment_method, 'subtotal' => $r->subtotal, 'discount' => $r->discount, 'total' => $r->total,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('supplier', 'Supplier'), Kit::col('dept', 'Departemen'),
            Kit::col('invoice', 'Faktur supplier'), Kit::col('method', 'Pembayaran'), Kit::col('subtotal', 'Subtotal', 'money', true),
            Kit::col('discount', 'Potongan', 'money', true), Kit::col('total', 'Total', 'money', true),
        ], $rows);
    }

    private static function purchaseReturns(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('purchase_returns', 'r')
            ->join('suppliers as s', 's.id', '=', 'r.supplier_id')
            ->leftJoin('purchases as p', 'p.id', '=', 'r.purchase_id')
            ->whereBetween('r.date', [$from, $to])
            ->when(! empty($f['supplier_id']), fn ($q) => $q->where('r.supplier_id', (int) $f['supplier_id']))
            ->orderBy('r.date')->orderBy('r.id')->limit(20000)
            ->get(['r.number', 'r.date', 's.name as supplier', 'p.number as purchase', 'r.refund_method', 'r.total'])
            ->map(fn ($r) => ['number' => $r->number, 'date' => Kit::date($r->date), 'supplier' => $r->supplier, 'purchase' => $r->purchase, 'method' => self::refund($r->refund_method), 'total' => $r->total])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('supplier', 'Supplier'), Kit::col('purchase', 'Pembelian asal'),
            Kit::col('method', 'Pengembalian'), Kit::col('total', 'Total', 'money', true),
        ], $rows);
    }

    private static function sales(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('sales', 's')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->leftJoin('departments as d', 'd.id', '=', 's.department_id')
            ->whereBetween('s.date', [$from, $to])
            ->when(! empty($f['customer_id']), fn ($q) => $q->where('s.customer_id', (int) $f['customer_id']))
            ->when(! empty($f['department_id']), fn ($q) => $q->where('s.department_id', (int) $f['department_id']))
            ->orderBy('s.date')->orderBy('s.id')->limit(20000)
            ->get(['s.number', 's.date', 'c.name as customer', 'd.name as dept', 's.source', 's.subtotal', 's.discount', 's.total', 's.cogs_total'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'customer' => $r->customer ?? 'Umum', 'dept' => $r->dept,
                'source' => $r->source === 'pos' ? 'Kasir' : 'Back office', 'subtotal' => $r->subtotal, 'discount' => $r->discount,
                'total' => $r->total, 'cogs' => $r->cogs_total, 'profit' => bcsub((string) $r->total, (string) $r->cogs_total, 2),
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('customer', 'Pelanggan'), Kit::col('dept', 'Departemen'),
            Kit::col('source', 'Asal'), Kit::col('subtotal', 'Subtotal', 'money', true), Kit::col('discount', 'Potongan', 'money', true),
            Kit::col('total', 'Total', 'money', true), Kit::col('cogs', 'HPP', 'money', true), Kit::col('profit', 'Laba kotor', 'money', true),
        ], $rows);
    }

    private static function saleReturns(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('sale_returns', 'r')
            ->leftJoin('customers as c', 'c.id', '=', 'r.customer_id')
            ->leftJoin('sales as s', 's.id', '=', 'r.sale_id')
            ->whereBetween('r.date', [$from, $to])
            ->when(! empty($f['customer_id']), fn ($q) => $q->where('r.customer_id', (int) $f['customer_id']))
            ->orderBy('r.date')->orderBy('r.id')->limit(20000)
            ->get(['r.number', 'r.date', 'c.name as customer', 's.number as sale', 'r.refund_method', 'r.total', 'r.cogs_total'])
            ->map(fn ($r) => ['number' => $r->number, 'date' => Kit::date($r->date), 'customer' => $r->customer ?? 'Umum', 'sale' => $r->sale, 'method' => self::refund($r->refund_method), 'total' => $r->total, 'cogs' => $r->cogs_total])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('customer', 'Pelanggan'), Kit::col('sale', 'Penjualan asal'),
            Kit::col('method', 'Pengembalian'), Kit::col('total', 'Total', 'money', true), Kit::col('cogs', 'HPP kembali', 'money', true),
        ], $rows);
    }

    private static function salesByItem(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $q = Kit::table('sale_lines', 'l', false)
            ->join('sales as s', 's.id', '=', 'l.sale_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')
            ->whereNull('s.deleted_at')
            ->whereBetween('s.date', [$from, $to])
            ->when(! empty($f['customer_id']), fn ($q) => $q->where('s.customer_id', (int) $f['customer_id']))
            ->when(! empty($f['department_id']), fn ($q) => $q->where('s.department_id', (int) $f['department_id']));
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name']);

        $rows = $q->groupBy('i.id', 'i.code', 'i.name', 'u.name')->orderBy('i.code')->limit(20000)
            ->selectRaw('i.code, i.name, u.name AS unit, SUM(l.qty_base) AS qty, SUM(l.total) AS total, SUM(l.cogs) AS cogs')->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'unit' => $r->unit, 'qty' => $r->qty, 'total' => $r->total, 'cogs' => $r->cogs, 'profit' => bcsub((string) $r->total, (string) $r->cogs, 2)])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('unit', 'Satuan dasar'), Kit::col('qty', 'Qty terjual', 'qty'),
            Kit::col('total', 'Nilai penjualan', 'money', true), Kit::col('cogs', 'HPP', 'money', true), Kit::col('profit', 'Laba kotor', 'money', true),
        ], $rows, 'Nilai penjualan per baris sebelum potongan faktur.');
    }

    private static function refund(?string $m): string
    {
        return ['cash' => 'Kas', 'bank' => 'Bank', 'payable' => 'Potong hutang', 'receivable' => 'Potong piutang'][$m] ?? (string) $m;
    }
}
