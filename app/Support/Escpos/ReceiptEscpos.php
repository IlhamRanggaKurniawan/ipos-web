<?php

namespace App\Support\Escpos;

/** Menyusun struk kasir (data dari PosController::receiptData) menjadi byte ESC/POS. */
final class ReceiptEscpos
{
    public static function render(array $r, int $cols, bool $drawer, ?string $tendered = null, ?string $change = null): string
    {
        $e = new Escpos($cols);
        $money = fn ($v) => number_format((float) $v, 0, ',', '.');

        $e->align('center')->bold(true)->size(2)->line($r['company']['name'] ?? '')->size(1)->bold(false);

        foreach ([$r['company']['address'] ?? null, $r['company']['phone'] ?? null] as $l) {
            if ($l) {
                $e->wrap($l);
            }
        }

        $e->align('left')->rule()
            ->line('No   : '.$r['number'])->line('Tgl  : '.$r['date'].' '.($r['time'] ?? ''))
            ->line('Kasir: '.($r['cashier'] ?? '-'))->line('Plg  : '.($r['customer'] ?? '-'))->rule();

        foreach ($r['lines'] as $l) {
            $e->wrap($l['name']);
            $e->pair('  '.$l['qty'].' '.$l['unit'].' x '.$money($l['price']), $money($l['total']));

            if (! empty($l['serials'])) {
                $e->wrap('  SN: '.implode(', ', $l['serials']));
            }
        }

        $e->rule();

        if ((float) $r['discount'] > 0) {
            $e->pair('Diskon', '-'.$money($r['discount']));
        }

        $e->bold(true)->pair('TOTAL', $money($r['total']))->bold(false);

        foreach ($r['payments'] as $p) {
            $e->pair($p['label'], $money($p['amount']));
        }

        if ($tendered !== null) {
            $e->pair('Diterima', $money($tendered))->pair('Kembali', $money($change ?? '0'));
        }

        $e->rule()->align('center')->line('Terima kasih')->feed(4)->cut();

        if ($drawer) {
            $e->drawer();
        }

        return $e->bytes();
    }
}
