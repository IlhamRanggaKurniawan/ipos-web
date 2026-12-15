<?php

namespace App\Domain\Reports\Definitions;

use App\Domain\Reports\ReportResult;

final class MasterReports
{
    private const TYPES = ['goods' => 'Barang', 'service' => 'Jasa', 'non_inventory' => 'Non persediaan', 'assembly' => 'Rakitan'];

    public static function definitions(): array
    {
        $g = 'Master';

        return [
            'master-items' => ['title' => 'Daftar Barang', 'group' => $g,
                'filters' => [['key' => 'type', 'label' => 'Tipe', 'type' => 'select', 'values' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(self::TYPES), array_values(self::TYPES))], Kit::text()],
                'run' => fn (array $f) => self::items($f)],
            'master-suppliers' => ['title' => 'Daftar Supplier', 'group' => $g, 'filters' => [Kit::text()],
                'run' => fn (array $f) => self::suppliers($f)],
            'master-customers' => ['title' => 'Daftar Pelanggan', 'group' => $g, 'filters' => [Kit::text()],
                'run' => fn (array $f) => self::customers($f)],
            'master-salespersons' => ['title' => 'Daftar Sales', 'group' => $g, 'filters' => [Kit::text()],
                'run' => fn (array $f) => self::salespersons($f)],
        ];
    }

    private static function items(array $f): ReportResult
    {
        $q = Kit::table('items', 'i')
            ->leftJoin('item_categories as c', 'c.id', '=', 'i.category_id')
            ->leftJoin('brands as b', 'b.id', '=', 'i.brand_id')
            ->leftJoin('units as u', 'u.id', '=', 'i.base_unit_id')
            ->when(! empty($f['type']), fn ($q) => $q->where('i.type', $f['type']));
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name']);

        $rows = $q->orderBy('i.code')->limit(20000)
            ->get(['i.code', 'i.name', 'i.type', 'c.name as category', 'b.name as brand', 'u.name as unit', 'i.cost_price', 'i.min_stock', 'i.sell_status'])
            ->map(fn ($r) => [
                'code' => $r->code, 'name' => $r->name, 'type' => self::TYPES[$r->type] ?? $r->type, 'category' => $r->category,
                'brand' => $r->brand, 'unit' => $r->unit, 'cost_price' => $r->cost_price, 'min_stock' => $r->min_stock, 'sell_status' => $r->sell_status,
            ])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Nama'), Kit::col('type', 'Tipe'), Kit::col('category', 'Kategori'),
            Kit::col('brand', 'Merek'), Kit::col('unit', 'Satuan dasar'), Kit::col('cost_price', 'Harga pokok', 'money'),
            Kit::col('min_stock', 'Stok minimum', 'qty'), Kit::col('sell_status', 'Status jual'),
        ], $rows);
    }

    private static function suppliers(array $f): ReportResult
    {
        $q = Kit::table('suppliers', 's');
        Kit::like($q, (string) ($f['search'] ?? ''), ['s.code', 's.name', 's.phone']);

        $rows = $q->orderBy('s.code')->limit(20000)->get(['s.code', 's.name', 's.address', 's.phone', 's.email', 's.is_active'])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'address' => $r->address, 'phone' => $r->phone, 'email' => $r->email, 'active' => $r->is_active ? 'Aktif' : 'Nonaktif'])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Nama'), Kit::col('address', 'Alamat'), Kit::col('phone', 'Telepon'),
            Kit::col('email', 'Email'), Kit::col('active', 'Status'),
        ], $rows);
    }

    private static function customers(array $f): ReportResult
    {
        $q = Kit::table('customers', 'c')->leftJoin('customer_groups as g', 'g.id', '=', 'c.group_id');
        Kit::like($q, (string) ($f['search'] ?? ''), ['c.code', 'c.name', 'c.phone']);

        $rows = $q->orderBy('c.code')->limit(20000)->get(['c.code', 'c.name', 'g.name as grp', 'c.address', 'c.phone', 'c.region', 'c.credit_limit', 'c.is_active'])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'grp' => $r->grp, 'address' => $r->address, 'phone' => $r->phone, 'region' => $r->region, 'credit_limit' => $r->credit_limit, 'active' => $r->is_active ? 'Aktif' : 'Nonaktif'])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Nama'), Kit::col('grp', 'Grup'), Kit::col('address', 'Alamat'),
            Kit::col('phone', 'Telepon'), Kit::col('region', 'Wilayah'), Kit::col('credit_limit', 'Batas kredit', 'money'), Kit::col('active', 'Status'),
        ], $rows);
    }

    private static function salespersons(array $f): ReportResult
    {
        $q = Kit::table('salespersons', 's');
        Kit::like($q, (string) ($f['search'] ?? ''), ['s.code', 's.name']);

        $rows = $q->orderBy('s.code')->limit(20000)->get(['s.code', 's.name', 's.phone', 's.commission_pct', 's.is_active'])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'phone' => $r->phone, 'commission' => $r->commission_pct, 'active' => $r->is_active ? 'Aktif' : 'Nonaktif'])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Nama'), Kit::col('phone', 'Telepon'), Kit::col('commission', 'Komisi (%)', 'qty'), Kit::col('active', 'Status'),
        ], $rows);
    }
}
