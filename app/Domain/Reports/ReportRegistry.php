<?php

namespace App\Domain\Reports;

use App\Domain\Reports\Definitions\AccountingReports;
use App\Domain\Reports\Definitions\DebtReports;
use App\Domain\Reports\Definitions\ExtraReports;
use App\Domain\Reports\Definitions\MasterReports;
use App\Domain\Reports\Definitions\StockReports;
use App\Domain\Reports\Definitions\TradeReports;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Support\Tenancy\CurrentCompany;

/** Katalog laporan (spesifikasi bagian 10). slug => [title, group, filters, run]. */
final class ReportRegistry
{
    private static ?array $all = null;

    public static function all(): array
    {
        return self::$all ??= array_merge(
            MasterReports::definitions(),
            TradeReports::definitions(),
            DebtReports::definitions(),
            StockReports::definitions(),
            AccountingReports::definitions(),
            ExtraReports::definitions(),
        );
    }

    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    public static function permission(string $slug): string
    {
        return 'report.'.str_replace('-', '_', $slug).'.view';
    }

    /** Daftar bentuk form izin untuk PermissionRegistry. */
    public static function forms(): array
    {
        return array_map(fn ($slug) => str_replace('-', '_', $slug), array_keys(self::all()));
    }

    /** Kelompok => daftar laporan yang boleh dilihat pengguna. */
    public static function visible(): array
    {
        $groups = [];

        foreach (self::all() as $slug => $def) {
            if (Gate::allows(self::permission($slug))) {
                $groups[$def['group']][] = ['slug' => $slug, 'title' => $def['title']];
            }
        }

        return $groups;
    }

    /** Nilai bawaan filter. */
    public static function defaults(array $def): array
    {
        $out = [];

        foreach ($def['filters'] as $f) {
            $out[$f['key']] = match ($f['type']) {
                'date' => match ($f['key']) {
                    'from' => now()->startOfMonth()->toDateString(),
                    default => now()->toDateString(),
                },
                default => '',
            };
        }

        return $out;
    }

    /** Opsi untuk filter bertipe select. */
    public static function options(array $filter): array
    {
        $company = CurrentCompany::id();
        $table = fn (string $t, string $label) => DB::table($t)->where('company_id', $company)->whereNull('deleted_at')
            ->orderBy($label === 'name' ? 'name' : 'code')->limit(2000)->get($label === 'name' ? ['id', 'name'] : ['id', 'code', 'name'])
            ->map(fn ($r) => ['value' => (string) $r->id, 'label' => $label === 'name' ? $r->name : "{$r->code} - {$r->name}"])->all();

        return match ($filter['options'] ?? '') {
            'departments' => $table('departments', 'name'),
            'suppliers' => $table('suppliers', 'name'),
            'customers' => $table('customers', 'name'),
            'items' => $table('items', 'code'),
            'accounts' => $table('accounts', 'code'),
            'salespersons' => $table('salespersons', 'code'),
            'banks' => $table('banks', 'name'),
            'serial_status' => [['value' => 'in_stock', 'label' => 'Di gudang'], ['value' => 'sold', 'label' => 'Terjual'], ['value' => 'returned', 'label' => 'Diretur ke supplier']],
            default => $filter['values'] ?? [],
        };
    }
}
