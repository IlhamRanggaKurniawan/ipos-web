<?php

namespace App\Domain\Accounting;

final class JournalSources
{
    public const LABELS = [
        'manual' => 'Jurnal manual',
        'cash_transaction' => 'Kas',
        'sale_order' => 'DP pesanan jual',
        'purchase_order' => 'DP pesanan beli',
        'year_closing' => 'Penutupan tahun',
        'opening_balance' => 'Saldo awal akun',
        'opening_payable' => 'Hutang awal',
        'opening_receivable' => 'Piutang awal',
        'opening_stock' => 'Saldo awal stok',
        'stock_adjustment' => 'Item masuk/keluar',
        'stock_opname' => 'Stok opname',
        'purchase' => 'Pembelian',
        'purchase_return' => 'Retur beli',
        'payable_payment' => 'Pembayaran hutang',
        'sale' => 'Penjualan',
        'sale_return' => 'Retur jual',
        'receivable_payment' => 'Pembayaran piutang',
    ];

    public static function label(?string $type): string
    {
        return $type === null ? self::LABELS['manual'] : (self::LABELS[$type] ?? $type);
    }
}