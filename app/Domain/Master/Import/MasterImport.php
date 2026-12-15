<?php

namespace App\Domain\Master\Import;

use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Models\Brand;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemCategory;
use App\Domain\Master\Models\Supplier;
use App\Domain\Master\Models\Unit;
use App\Support\Tenancy\TenantRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Import Excel untuk item, pelanggan, dan supplier. Semua-atau-tidak-sama-sekali: bila ada satu baris salah,
 * tidak ada yang disimpan dan semua kesalahan dilaporkan per baris.
 */
final class MasterImport
{
    public const MAX_ROWS = 2000;

    private bool $create = false;

    private const ATTRIBUTES = ['code' => 'kode', 'name' => 'nama', 'cost_price' => 'harga_pokok', 'min_stock' => 'stok_minimum', 'disc1' => 'diskon1', 'disc2' => 'diskon2', 'disc3' => 'diskon3',
        'credit_limit' => 'batas_kredit', 'phone' => 'telepon', 'region' => 'wilayah', 'email' => 'email', 'units.0.barcode' => 'barcode'];

    private const MESSAGES = ['unique' => ':attribute sudah dipakai.', 'required' => ':attribute wajib diisi.', 'numeric' => ':attribute harus berupa angka.',
        'min' => ':attribute tidak boleh negatif.', 'max' => ':attribute terlalu panjang/besar.', 'between' => ':attribute harus 0 sampai 100.', 'string' => ':attribute tidak valid.'];

    /**
     * Nama kolom lain yang dikenali (ekspor Excel dari iPos lama dan sebutan umum) -> nama kolom templat.
     * [VERIFIKASI] belum dicocokkan dengan berkas ekspor iPos 3.x yang sebenarnya.
     */
    private const ALIASES = [
        'kode barang' => 'kode', 'kode item' => 'kode', 'kode pelanggan' => 'kode', 'kode supplier' => 'kode', 'kode customer' => 'kode',
        'nama barang' => 'nama', 'nama item' => 'nama', 'nama pelanggan' => 'nama', 'nama supplier' => 'nama', 'nama customer' => 'nama',
        'kategori' => 'jenis', 'jenis barang' => 'jenis', 'merk' => 'merek', 'unit' => 'satuan',
        'harga beli' => 'harga_pokok', 'harga pokok' => 'harga_pokok', 'hpp' => 'harga_pokok', 'harga jual' => 'harga_jual', 'harga jual 1' => 'harga_jual',
        'stok minimal' => 'stok_minimum', 'stok minimum' => 'stok_minimum', 'min stok' => 'stok_minimum',
        'telp' => 'telepon', 'no telp' => 'telepon', 'no. telp' => 'telepon', 'hp' => 'telepon', 'limit kredit' => 'batas_kredit', 'kota' => 'wilayah',
        'group' => 'grup', 'kelompok' => 'grup', 'status' => 'aktif', 'e-mail' => 'email',
    ];

    private const REQUIRED = ['items' => ['kode', 'nama', 'satuan', 'harga_jual'], 'customers' => ['kode', 'nama', 'grup'], 'suppliers' => ['kode', 'nama']];

    private const TYPES = ['barang' => 'goods', 'jasa' => 'service', 'non persediaan' => 'non_inventory', 'non_persediaan' => 'non_inventory'];

    public static function kinds(): array
    {
        return [
            'items' => ['title' => 'Barang & Jasa', 'permission' => 'master.item.create',
                'columns' => ['kode', 'nama', 'tipe', 'jenis', 'merek', 'satuan', 'harga_pokok', 'harga_jual', 'barcode', 'stok_minimum', 'diskon1', 'diskon2', 'diskon3', 'dijual'],
                'example' => ['BRG-001', 'Contoh Barang', 'barang', 'Umum', 'Merek A', 'Pcs', '5000', '7500', '8999999999999', '5', '0', '0', '0', 'ya'],
                'help' => 'Tipe: barang, jasa, atau non persediaan. Jenis, merek, dan satuan harus sudah ada di master (jenis/merek boleh kosong). Mode harga: tunggal. Dijual: ya/tidak.'],
            'customers' => ['title' => 'Pelanggan', 'permission' => 'master.customer.create',
                'columns' => ['kode', 'nama', 'grup', 'alamat', 'telepon', 'batas_kredit', 'wilayah', 'aktif'],
                'example' => ['PLG-001', 'Contoh Pelanggan', 'Umum', 'Jl. Contoh 1', '08123456789', '0', 'Kota A', 'ya'],
                'help' => 'Grup harus sudah ada di master Grup Pelanggan. Aktif: ya/tidak.'],
            'suppliers' => ['title' => 'Supplier', 'permission' => 'master.supplier.create',
                'columns' => ['kode', 'nama', 'alamat', 'telepon', 'email', 'aktif'],
                'example' => ['SUP-001', 'Contoh Supplier', 'Jl. Contoh 2', '0211234567', 'sup@contoh.id', 'ya'],
                'help' => 'Aktif: ya/tidak.'],
        ];
    }

    public function template(string $kind): Xlsx
    {
        $cfg = self::kinds()[$kind];
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Data');
        $sheet->fromArray([$cfg['columns'], $cfg['example']], null, 'A1');
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);

        foreach (range(1, count($cfg['columns'])) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $book->createSheet()->setTitle('Petunjuk')->fromArray([['Petunjuk'], [$cfg['help']], ['Baris 2 adalah contoh; hapus sebelum mengunggah. Kolom kode wajib unik. Maksimal '.self::MAX_ROWS.' baris.']], null, 'A1');
        $book->setActiveSheetIndex(0);

        return new Xlsx($book);
    }

    /**
     * @return array{imported:int, errors: array<int, string>}
     */
    public function handle(string $kind, string $path, bool $createMaster = false): array
    {
        $rows = $this->read($path, self::kinds()[$kind]['columns'], self::REQUIRED[$kind]);

        if (is_string($rows)) {
            return ['imported' => 0, 'errors' => [$rows]];
        }

        $errors = [];
        $valid = [];
        $seen = [];
        $this->create = $createMaster;
        DB::beginTransaction(); // master yang dibuat otomatis ikut dibatalkan bila ada baris salah

        foreach ($rows as $line => $row) {
            $code = mb_strtolower((string) ($row['kode'] ?? ''));

            if ($code !== '' && isset($seen[$code])) {
                $errors[] = "Baris {$line}: kode '{$row['kode']}' ganda dengan baris {$seen[$code]}.";
                continue;
            }

            $seen[$code] = $line;
            [$data, $problems] = $this->{'map'.ucfirst($kind)}($row);

            foreach ($problems as $p) {
                $errors[] = "Baris {$line}: {$p}";
            }

            if (! $problems) {
                $valid[$line] = $data;
            }
        }

        if ($errors) {
            DB::rollBack();

            return ['imported' => 0, 'errors' => $errors];
        }

        try {
            foreach ($valid as $data) {
                match ($kind) {
                    'items' => app(SaveItem::class)->handle($data),
                    'customers' => Customer::create($data),
                    'suppliers' => Supplier::create($data),
                };
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        DB::commit();

        return ['imported' => count($valid), 'errors' => []];
    }

    /** @return array<int, array<string, string>>|string baris berindeks nomor baris Excel; string = pesan galat */
    private function read(string $path, array $columns, array $required): array|string
    {
        try {
            $sheet = IOFactory::load($path)->getSheet(0);
        } catch (\Throwable) {
            return 'Berkas tidak dapat dibaca; gunakan format .xlsx dari templat.';
        }

        $data = $sheet->toArray(null, true, false, false);
        $header = array_map(function ($h) {
            $h = mb_strtolower(trim((string) $h));

            return self::ALIASES[$h] ?? str_replace(' ', '_', $h);
        }, array_shift($data) ?? []);
        $missing = array_diff($required, $header);

        if ($missing) {
            return 'Kolom tidak ditemukan: '.implode(', ', $missing).'. Gunakan templat resmi.';
        }

        $rows = [];

        foreach ($data as $i => $cells) {
            $row = array_fill_keys($columns, '');

            foreach ($header as $c => $name) {
                if ($name !== '') {
                    $row[$name] = trim((string) ($cells[$c] ?? ''));
                }
            }

            if (implode('', $row) === '') {
                continue; // baris kosong
            }

            $rows[$i + 2] = $row;
        }

        if (count($rows) > self::MAX_ROWS) {
            return 'Maksimal '.self::MAX_ROWS.' baris per berkas.';
        }

        return $rows ?: 'Berkas tidak berisi data.';
    }

    private function bool(string $v, bool $default = true): bool
    {
        return $v === '' ? $default : in_array(mb_strtolower($v), ['ya', 'y', '1', 'true', 'aktif', 'dijual'], true);
    }

    private function mapItems(array $r): array
    {
        $problems = [];
        $type = self::TYPES[mb_strtolower($r['tipe'] === '' ? 'barang' : $r['tipe'])] ?? null;

        if (! $type) {
            $problems[] = "tipe '{$r['tipe']}' tidak dikenal (barang/jasa/non persediaan).";
        }

        $unit = Unit::query()->whereRaw('lower(name) = ?', [mb_strtolower($r['satuan'])])->value('id');
        $cat = $r['jenis'] === '' ? null : ItemCategory::query()->whereRaw('lower(name) = ?', [mb_strtolower($r['jenis'])])->value('id');
        $brand = $r['merek'] === '' ? null : Brand::query()->whereRaw('lower(name) = ?', [mb_strtolower($r['merek'])])->value('id');

        if ($this->create) { // master yang belum ada dibuat otomatis (dalam transaksi impor)
            $unit ??= $r['satuan'] === '' ? null : Unit::create(['name' => $r['satuan']])->id;
            $cat ??= $r['jenis'] === '' ? null : ItemCategory::create(['name' => $r['jenis']])->id;
            $brand ??= $r['merek'] === '' ? null : Brand::create(['name' => $r['merek']])->id;
        }

        if (! $unit) {
            $problems[] = "satuan '{$r['satuan']}' tidak ada di master.";
        }

        if ($r['jenis'] !== '' && ! $cat) {
            $problems[] = "jenis '{$r['jenis']}' tidak ada di master.";
        }

        if ($r['merek'] !== '' && ! $brand) {
            $problems[] = "merek '{$r['merek']}' tidak ada di master.";
        }

        $num = fn (string $k) => $r[$k] === '' ? null : str_replace(',', '.', $r[$k]);
        $data = [
            'code' => $r['kode'], 'name' => $r['nama'], 'type' => $type, 'category_id' => $cat, 'brand_id' => $brand,
            'base_unit_id' => $unit, 'cost_price' => $num('harga_pokok'), 'sell_status' => $this->bool($r['dijual']) ? 'active' : 'inactive',
            'price_mode' => 'single', 'disc1' => $num('diskon1'), 'disc2' => $num('diskon2'), 'disc3' => $num('diskon3'),
            'min_stock' => $num('stok_minimum'), 'track_serial' => false,
            'units' => [['unit_id' => $unit, 'conversion' => '1', 'barcode' => $r['barcode'] ?: null, 'cost_price' => $num('harga_pokok'), 'sell_price' => $num('harga_jual')]],
            'tiers' => [], 'level_prices' => [], 'components' => [],
        ];

        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999999'];
        $disc = ['nullable', 'numeric', 'between:0,100'];
        $v = Validator::make($data + ['sell' => $num('harga_jual')], [
            'code' => ['required', 'string', 'max:50', TenantRule::unique('items', 'code')],
            'name' => ['required', 'string', 'max:200'],
            'cost_price' => $money, 'disc1' => $disc, 'disc2' => $disc, 'disc3' => $disc, 'min_stock' => $money,
            'sell' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'units.0.barcode' => ['nullable', 'string', 'max:100'],
        ], self::MESSAGES + ['sell.required' => 'harga_jual wajib diisi.'], self::ATTRIBUTES);

        return [$data, array_merge($problems, $v->errors()->all())];
    }

    private function mapCustomers(array $r): array
    {
        $group = CustomerGroup::query()->whereRaw('lower(name) = ?', [mb_strtolower($r['grup'])])->value('id');
        $group ??= $this->create && $r['grup'] !== '' ? CustomerGroup::create(['name' => $r['grup'], 'level' => 1])->id : null;
        $data = [
            'code' => $r['kode'], 'name' => $r['nama'], 'group_id' => $group, 'address' => $r['alamat'] ?: null, 'phone' => $r['telepon'] ?: null,
            'credit_limit' => $r['batas_kredit'] === '' ? 0 : str_replace(',', '.', $r['batas_kredit']), 'region' => $r['wilayah'] ?: null,
            'is_active' => $this->bool($r['aktif']),
        ];
        $v = Validator::make($data, [
            'code' => ['required', 'string', 'max:30', TenantRule::unique('customers', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'group_id' => ['required'],
            'phone' => ['nullable', 'string', 'max:50'], 'region' => ['nullable', 'string', 'max:100'],
            'credit_limit' => ['numeric', 'min:0', 'max:9999999999999'],
        ], self::MESSAGES + ['group_id.required' => "grup '{$r['grup']}' tidak ada di master."], self::ATTRIBUTES);

        return [$data, $v->errors()->all()];
    }

    private function mapSuppliers(array $r): array
    {
        $data = ['code' => $r['kode'], 'name' => $r['nama'], 'address' => $r['alamat'] ?: null, 'phone' => $r['telepon'] ?: null, 'email' => $r['email'] ?: null, 'is_active' => $this->bool($r['aktif'])];
        $v = Validator::make($data, [
            'code' => ['required', 'string', 'max:30', TenantRule::unique('suppliers', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'string', 'max:150'],
        ], self::MESSAGES, self::ATTRIBUTES);

        return [$data, $v->errors()->all()];
    }
}
