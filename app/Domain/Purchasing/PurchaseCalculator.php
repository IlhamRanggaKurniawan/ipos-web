<?php

namespace App\Domain\Purchasing;

use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

final class PurchaseCalculator
{
    /**
     * @param array<int, array<string, mixed>> $lines hasil StockDocumentLines::resolve (qty, qty_base, input[price, disc1..3])
     * @return array{rows: array<int, array{net:string, cost:string, unit_cost:string}>, subtotal:string, discount:string, total:string}
     */
    public static function compute(array $lines, string $invoiceDiscount, int $digits): array
    {
        $scale = min($digits, 2); // kolom uang 2 desimal [VERIFIKASI]
        $subtotal = '0';
        $rows = [];

        foreach ($lines as $l) {
            $in = $l['input'];
            $factor = '1';

            foreach (['disc1', 'disc2', 'disc3'] as $key) {
                $factor = bcmul($factor, bcsub('1', bcdiv((string) ($in[$key] ?? 0), '100', 10), 10), 10);
            }

            $gross = bcmul($l['qty'], (string) $in['price'], 10);
            $net = Decimal::round(bcmul($gross, $factor, 10), $scale);

            $rows[] = ['net' => $net];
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
            $row['cost'] = bcsub($row['net'], $share, $scale);

            if (bccomp($row['cost'], '0', $scale) < 0) {
                throw ValidationException::withMessages(['discount' => 'Potongan faktur terlalu besar untuk salah satu baris.']);
            }

            $row['unit_cost'] = Decimal::round(bcdiv($row['cost'], $lines[$i]['qty_base'], 10), 4);
        }
        unset($row);

        return [
            'rows' => $rows,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => bcsub($subtotal, $discount, $scale),
        ];
    }
}