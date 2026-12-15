<?php

namespace App\Domain\Master;

use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Brand;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\ItemCategory;
use App\Domain\Master\Models\Salesperson;
use App\Domain\Master\Models\Supplier;
use App\Domain\Master\Models\Unit;
use Illuminate\Support\Facades\Gate;
use App\Domain\Accounting\Models\Account;

final class MasterEntities
{
    public static function all(): array
    {
        $active = ['key' => 'is_active', 'label' => 'Aktif', 'type' => 'boolean', 'default' => true, 'list' => true];

        return [
            'categories' => [
                'model' => ItemCategory::class, 'table' => 'item_categories', 'form' => 'item_category',
                'title' => 'Jenis Barang', 'search' => ['name'], 'order' => 'name',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nama jenis', 'type' => 'text', 'required' => true, 'max' => 100, 'unique' => true, 'list' => true],
                ],
            ],
            'brands' => [
                'model' => Brand::class, 'table' => 'brands', 'form' => 'brand',
                'title' => 'Merek', 'search' => ['name'], 'order' => 'name',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nama merek', 'type' => 'text', 'required' => true, 'max' => 100, 'unique' => true, 'list' => true],
                ],
            ],
            'units' => [
                'model' => Unit::class, 'table' => 'units', 'form' => 'unit',
                'title' => 'Satuan', 'search' => ['name'], 'order' => 'name',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nama satuan', 'type' => 'text', 'required' => true, 'max' => 50, 'unique' => true, 'list' => true],
                ],
            ],
            'departments' => [
                'model' => Department::class, 'table' => 'departments', 'form' => 'department',
                'title' => 'Gudang / Departemen', 'search' => ['code', 'name'], 'order' => 'code',
                'fields' => [
                    ['key' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true, 'max' => 20, 'unique' => true, 'list' => true],
                    ['key' => 'name', 'label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 100, 'list' => true],
                    ['key' => 'is_store', 'label' => 'Toko (tempat jual)', 'type' => 'boolean', 'default' => true, 'list' => true],
                ],
            ],
            'banks' => [
                'model' => Bank::class, 'table' => 'banks', 'form' => 'bank',
                'title' => 'Bank', 'search' => ['name', 'account_no'], 'order' => 'name',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nama bank', 'type' => 'text', 'required' => true, 'max' => 100, 'list' => true],
                    ['key' => 'account_no', 'label' => 'No. rekening', 'type' => 'text', 'max' => 50, 'list' => true],
                    ['key' => 'account_id', 'label' => 'Akun kas/bank', 'type' => 'select', 'list' => true, 'table' => 'accounts', 'source' => Account::class, 'where' => ['is_cash' => true], 'label_columns' => ['code', 'name']],
                ],
            ],
            'suppliers' => [
                'model' => Supplier::class, 'table' => 'suppliers', 'form' => 'supplier',
                'title' => 'Supplier', 'search' => ['code', 'name'], 'order' => 'code',
                'fields' => [
                    ['key' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true, 'max' => 30, 'unique' => true, 'list' => true],
                    ['key' => 'name', 'label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 150, 'list' => true],
                    ['key' => 'address', 'label' => 'Alamat', 'type' => 'textarea'],
                    ['key' => 'phone', 'label' => 'Telepon', 'type' => 'text', 'max' => 50, 'list' => true],
                    ['key' => 'email', 'label' => 'Email', 'type' => 'text', 'max' => 150],
                    $active,
                ],
            ],
            'customer-groups' => [
                'model' => CustomerGroup::class, 'table' => 'customer_groups', 'form' => 'customer_group',
                'title' => 'Grup Pelanggan', 'search' => ['name'], 'order' => 'level',
                'fields' => [
                    ['key' => 'name', 'label' => 'Nama grup', 'type' => 'text', 'required' => true, 'max' => 100, 'unique' => true, 'list' => true],
                    ['key' => 'level', 'label' => 'Level harga', 'type' => 'number', 'integer' => true, 'min' => 1, 'max' => 99, 'required' => true, 'default' => 1, 'list' => true],
                    ['key' => 'point_mode', 'label' => 'Mode point', 'type' => 'select', 'required' => true, 'default' => 'none', 'list' => true, 'options' => [
                        ['value' => 'none', 'label' => 'Tanpa point'],
                        ['value' => 'exchange', 'label' => 'Point tukar barang'],
                        ['value' => 'discount', 'label' => 'Point jadi potongan'],
                    ]],
                    ['key' => 'point_per_amount', 'label' => 'Belanja per 1 poin (Rp)', 'type' => 'number', 'default' => 0],
                    ['key' => 'point_value', 'label' => 'Nilai 1 poin (Rp)', 'type' => 'number', 'default' => 0],
                ],
            ],
            'customers' => [
                'model' => Customer::class, 'table' => 'customers', 'form' => 'customer',
                'title' => 'Pelanggan', 'search' => ['code', 'name'], 'order' => 'code',
                'fields' => [
                    ['key' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true, 'max' => 30, 'unique' => true, 'list' => true],
                    ['key' => 'name', 'label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 150, 'list' => true],
                    ['key' => 'group_id', 'label' => 'Grup', 'type' => 'select', 'required' => true, 'list' => true, 'table' => 'customer_groups', 'source' => CustomerGroup::class],
                    ['key' => 'address', 'label' => 'Alamat', 'type' => 'textarea'],
                    ['key' => 'phone', 'label' => 'Telepon', 'type' => 'text', 'max' => 50, 'list' => true],
                    ['key' => 'credit_limit', 'label' => 'Batas kredit (Rp)', 'type' => 'number', 'default' => 0],
                    ['key' => 'region', 'label' => 'Wilayah', 'type' => 'text', 'max' => 100],
                    $active,
                ],
            ],
            'salespersons' => [
                'model' => Salesperson::class, 'table' => 'salespersons', 'form' => 'salesperson',
                'title' => 'Sales', 'search' => ['code', 'name'], 'order' => 'code',
                'fields' => [
                    ['key' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true, 'max' => 30, 'unique' => true, 'list' => true],
                    ['key' => 'name', 'label' => 'Nama', 'type' => 'text', 'required' => true, 'max' => 100, 'list' => true],
                    ['key' => 'phone', 'label' => 'Telepon', 'type' => 'text', 'max' => 50],
                    ['key' => 'commission_pct', 'label' => 'Komisi (%)', 'type' => 'number', 'min' => 0, 'max' => 100, 'default' => 0, 'list' => true],
                    $active,
                ],
            ],
        ];
    }

    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    public static function find(string $slug): array
    {
        return self::all()[$slug] ?? abort(404);
    }

    /** Tab yang boleh dilihat pengguna. */
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('master.item.view')) {
            $tabs[] = ['slug' => 'items', 'title' => 'Barang & Jasa', 'href' => route('master.items.index')];
        }

        foreach (self::all() as $slug => $def) {
            if (Gate::allows("master.{$def['form']}.view")) {
                $tabs[] = ['slug' => $slug, 'title' => $def['title'], 'href' => route('master.crud.index', $slug)];
            }
        }

        if (Gate::any(['master.item.create', 'master.customer.create', 'master.supplier.create'])) {
            $tabs[] = ['slug' => 'import', 'title' => 'Import Excel', 'href' => route('master.import.index')];
        }

        return $tabs;
    }

    /** Field untuk React; field select dengan 'source' diisi opsi dari data perusahaan yang aktif. */
    public static function fieldsWithOptions(array $def): array
    {
        return array_map(function (array $f) {
            if (isset($f['source'])) {
                $cols = $f['label_columns'] ?? ['name'];
                $f['options'] = $f['source']::query()
                    ->when(isset($f['where']), fn ($q) => $q->where($f['where']))
                    ->orderBy($cols[0])->get(array_merge(['id'], $cols))
                    ->map(fn ($r) => [
                        'value' => $r->id,
                        'label' => implode(' - ', array_map(fn ($c) => $r->{$c}, $cols)),
                    ])->all();
                unset($f['source'], $f['where'], $f['label_columns']);
            }

            return $f;
        }, $def['fields']);
    }
}
