<?php

namespace App\Domain\Reports\Definitions;

use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Pembantu bersama definisi laporan. Semua query wajib menyaring company_id sendiri (BR-20). */
final class Kit
{
    public static function company(): int
    {
        return (int) CurrentCompany::id();
    }

    /** Tabel dengan saringan perusahaan dan soft delete. */
    public static function table(string $table, ?string $alias = null, bool $soft = true): Builder
    {
        $a = $alias ?? $table;
        $q = DB::table($alias ? "{$table} as {$alias}" : $table)->where("{$a}.company_id", self::company());

        return $soft ? $q->whereNull("{$a}.deleted_at") : $q;
    }

    public static function col(string $key, string $label, string $type = 'text', bool $sum = false): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'sum' => $sum];
    }

    public static function from(): array
    {
        return ['key' => 'from', 'label' => 'Dari tanggal', 'type' => 'date'];
    }

    public static function to(): array
    {
        return ['key' => 'to', 'label' => 'Sampai tanggal', 'type' => 'date'];
    }

    public static function asOf(): array
    {
        return ['key' => 'as_of', 'label' => 'Per tanggal', 'type' => 'date'];
    }

    public static function select(string $key, string $label, string $options): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'select', 'options' => $options];
    }

    public static function text(string $key = 'search', string $label = 'Cari'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'text'];
    }

    public static function range(array $f): array
    {
        $from = ! empty($f['from']) ? $f['from'] : now()->startOfMonth()->toDateString();
        $to = ! empty($f['to']) ? $f['to'] : now()->toDateString();

        return [$from, $to];
    }

    public static function asOfDate(array $f): string
    {
        return ! empty($f['as_of']) ? $f['as_of'] : now()->toDateString();
    }

    public static function like(Builder $q, string $search, array $columns): Builder
    {
        if (trim($search) === '') {
            return $q;
        }

        return $q->where(function ($w) use ($search, $columns) {
            foreach ($columns as $c) {
                $w->orWhere($c, 'ilike', '%'.trim($search).'%');
            }
        });
    }

    public static function date(mixed $v): ?string
    {
        return $v === null ? null : substr((string) $v, 0, 10);
    }
}
