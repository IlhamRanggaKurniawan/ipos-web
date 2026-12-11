<?php

namespace App\Domain\Sales;

use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

final class SaleCalculator
{
    /**
     * @return array{rows: array<int, array{gross:string, net:string, total:string}>, gross_total:string, subtotal:string, discount:string, total:string}
     */
    public static function compute(array $lines, string $invoiceDiscount, int $digits): array
    {
        $scale = min($digits, 2); // kolom uang 2 desimal [VERIFIKASI]
        $grossTotal = '0';
        $subtotal = '0';
        $rows = [];

        foreach ($lines as $l) {
            $in = $l['input'];
            $factor = '1';

            foreach (['disc1', 'disc2', 'disc3'] as $key) {
                $factor = bcmul($factor, bcsub('1', bcdiv((string) ($in[$key] ?? 0), '100', 10), 10), 10);
            }

            $grossRaw = bcmul($l['qty'], (string) $in['price'], 10);
            $gross = Decimal::round($grossRaw, $scale);
            $net = Decimal::round(bcsub(bcmul($grossRaw, $factor, 10), (string) ($in['line_discount'] ?? 0), 10), $scale);

            if (bccomp($net, '0', $scale) < 0) {
                throw ValidationException::withMessages(['lines' => "Potongan baris melebihi nilai baris item {$l['item']->code}."]);
            }

            $rows[] = ['gross' => $gross, 'net' => $net];
            $grossTotal = bcadd($grossTotal, $gross, $scale);
            $subtotal = bcadd($subtotal, $net, $scale);
        }

        $discount = Decimal::round($invoiceDiscount, $scale);

        if (bccomp($discount, $subtotal, $scale) > 0) {
            throw ValidationException::withMessages(['discount' => 'Potongan faktur melebihi subtotal.']);
        }

        // Potongan faktur dibagi proporsional ke baris; baris terakhir menyerap sisa pembulatan.
        $allocated = '0';
        $last = count($rows) - 1;
        $hasSubtotal = bccomp($subtotal, '0', $scale) > 0;

        foreach ($rows as $i => &$row) {
            if (! $hasSubtotal) {
                $share = '0';
            } elseif ($i === $last) {
                $share = bcsub($discount, $allocated, $scale);
            } else {
                $share = Decimal::round(bcdiv(bcmul($discount, $row['net'], 10), $subtotal, 10), $scale);
            }

            $allocated = bcadd($allocated, $share, $scale);
            $row['total'] = bcsub($row['net'], $share, $scale);

            if (bccomp($row['total'], '0', $scale) < 0) {
                throw ValidationException::withMessages(['discount' => 'Potongan faktur terlalu besar untuk salah satu baris.']);
            }
        }
        unset($row);

        return [
            'rows' => $rows,
            'gross_total' => $grossTotal,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => bcsub($subtotal, $discount, $scale),
        ];
    }
}