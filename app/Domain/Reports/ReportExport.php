<?php

namespace App\Domain\Reports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Ekspor Excel: angka diekspor sebagai angka agar bisa dijumlah di lembar kerja. */
final class ReportExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public function __construct(private ReportResult $result) {}

    public function headings(): array
    {
        return array_column($this->result->columns, 'label');
    }

    public function array(): array
    {
        $out = [];

        foreach ($this->result->rows as $row) {
            $line = [];

            foreach ($this->result->columns as $col) {
                $v = $row[$col['key']] ?? null;
                $line[] = in_array($col['type'] ?? 'text', ['money', 'qty'], true) && $v !== null && $v !== '' ? (float) $v : $v;
            }

            $out[] = $line;
        }

        if (($totals = $this->result->totals()) !== null) {
            $line = [];

            foreach ($this->result->columns as $i => $col) {
                $line[] = isset($totals[$col['key']]) ? (float) $totals[$col['key']] : ($i === 0 ? 'TOTAL' : null);
            }

            $out[] = $line;
        }

        return $out;
    }
}
