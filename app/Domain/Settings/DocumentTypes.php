<?php

namespace App\Domain\Settings;

final class DocumentTypes
{
    /** Jenis dokumen bernomor. Tiap tahap berikutnya menambah jenisnya di sini dan menyeed penghitungnya. */
    public const LABELS = [
        'journal' => 'Jurnal',
        'stock_adjustment_in' => 'Item Masuk',
        'stock_adjustment_out' => 'Item Keluar',
        'stock_opname' => 'Stok Opname',
        'stock_transfer' => 'Transfer Gudang',
        'purchase' => 'Pembelian',
        'purchase_return' => 'Retur Beli',
        'payable_payment' => 'Pembayaran Hutang',
        'sale' => 'Penjualan',
        'pos_sale' => 'Penjualan Kasir',
        'sale_return' => 'Retur Jual',
        'receivable_payment' => 'Pembayaran Piutang',
        'cash_in' => 'Kas Masuk',
        'cash_out' => 'Kas Keluar',
        'cash_transfer' => 'Transfer Kas',
        'sale_order' => 'Pesanan Jual',
        'purchase_order' => 'Pesanan Beli',
        'opening_payable' => 'Hutang Awal',
        'opening_receivable' => 'Piutang Awal',
    ];

    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? $type;
    }

    public static function options(): array
    {
        return array_map(
            fn ($value, $label) => ['value' => $value, 'label' => $label],
            array_keys(self::LABELS),
            array_values(self::LABELS),
        );
    }
}
