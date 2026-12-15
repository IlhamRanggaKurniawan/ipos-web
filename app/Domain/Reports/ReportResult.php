<?php

namespace App\Domain\Reports;

use App\Support\Decimal;

/**
 * Hasil laporan generik. Kolom: ['key','label','type'=>text|date|money|qty,'sum'=>bool]. Baris: array asosiatif;
 * kunci khusus `_style` = header|total|sub untuk baris laporan keuangan.
 */
final class ReportResult
{
    public function __construct(
        public array $columns,
        public array $rows,
        public ?string $notice = null,
    ) {}

    /** Total kolom bertanda sum; null bila tidak ada kolom yang dijumlahkan. */
    public function totals(): ?array
    {
        $sums = [];

        foreach ($this->columns as $col) {
            if (! empty($col['sum'])) {
                $sums[$col['key']] = '0';
            }
        }

        if ($sums === []) {
            return null;
        }

        foreach ($this->rows as $row) {
            if (isset($row['_style'])) {
                continue;
            }

            foreach ($sums as $key => $sum) {
                $sums[$key] = bcadd($sum, (string) ($row[$key] ?? 0), 4);
            }
        }

        return $sums;
    }

    public static function format(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money' => Decimal::money((string) $value),
            'qty' => Decimal::trim(Decimal::round((string) $value, 4)),
            default => (string) $value,
        };
    }

    /** Baris siap tampil: nilai terformat, urut sesuai kolom. */
    public function display(): array
    {
        return array_map(function (array $row) {
            $cells = [];

            foreach ($this->columns as $col) {
                $cells[] = self::format($row[$col['key']] ?? null, $col['type'] ?? 'text');
            }

            return ['cells' => $cells, 'style' => $row['_style'] ?? null];
        }, $this->rows);
    }

    public function displayTotals(): ?array
    {
        $totals = $this->totals();

        if ($totals === null) {
            return null;
        }

        return array_map(
            fn ($col) => isset($totals[$col['key']]) ? self::format($totals[$col['key']], $col['type'] ?? 'text') : '',
            $this->columns,
        );
    }
}
