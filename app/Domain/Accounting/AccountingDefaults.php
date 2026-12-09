<?php

namespace App\Domain\Accounting;

final class AccountingDefaults
{
    /** [kode, nama, tipe, saldo normal, akun kas/bank]. Lampiran B + 5-1100 (kunci purchase_discount). */
    public const ACCOUNTS = [
        ['1-1100', 'Kas', 'asset', 'debit', true],
        ['1-1200', 'Bank', 'asset', 'debit', true],
        ['1-1300', 'Piutang Usaha', 'asset', 'debit', false],
        ['1-1400', 'Persediaan Barang', 'asset', 'debit', false],
        ['1-1500', 'Uang Muka Supplier', 'asset', 'debit', false],
        ['1-1600', 'PPN Masukan', 'asset', 'debit', false],
        ['2-1100', 'Hutang Usaha', 'liability', 'credit', false],
        ['2-1200', 'Uang Muka Pelanggan', 'liability', 'credit', false],
        ['2-1300', 'PPN Keluaran', 'liability', 'credit', false],
        ['3-1000', 'Modal', 'equity', 'credit', false],
        ['3-2000', 'Laba Ditahan', 'equity', 'credit', false],
        ['3-3000', 'Laba Tahun Berjalan', 'equity', 'credit', false],
        ['4-1000', 'Penjualan', 'revenue', 'credit', false],
        ['4-1100', 'Diskon Penjualan', 'revenue', 'debit', false],
        ['4-1200', 'Retur Penjualan', 'revenue', 'debit', false],
        ['5-1000', 'Harga Pokok Penjualan', 'cogs', 'debit', false],
        ['5-1100', 'Diskon Pembelian', 'cogs', 'credit', false],
        ['5-2000', 'Selisih Stok', 'expense', 'debit', false],
        ['6-1000', 'Beban Operasional', 'expense', 'debit', false],
    ];

    /** kunci => [label, kode akun bawaan, tipe akun yang diizinkan, harus akun kas/bank] */
    public const SETTINGS = [
        'cash' => ['Kas', '1-1100', ['asset'], true],
        'bank' => ['Bank', '1-1200', ['asset'], true],
        'receivable' => ['Piutang usaha', '1-1300', ['asset'], false],
        'payable' => ['Hutang usaha', '2-1100', ['liability'], false],
        'inventory' => ['Persediaan barang', '1-1400', ['asset'], false],
        'sales' => ['Penjualan', '4-1000', ['revenue'], false],
        'sales_discount' => ['Diskon penjualan', '4-1100', ['revenue'], false],
        'sales_return' => ['Retur penjualan', '4-1200', ['revenue'], false],
        'cogs' => ['Harga pokok penjualan', '5-1000', ['cogs'], false],
        'vat_out' => ['PPN keluaran', '2-1300', ['liability'], false],
        'vat_in' => ['PPN masukan', '1-1600', ['asset'], false],
        'purchase_discount' => ['Diskon pembelian', '5-1100', ['cogs'], false],
        'customer_deposit' => ['Uang muka pelanggan', '2-1200', ['liability'], false],
        'supplier_deposit' => ['Uang muka supplier', '1-1500', ['asset'], false],
        'stock_adjustment' => ['Selisih stok', '5-2000', ['expense', 'cogs'], false],
        'retained_earnings' => ['Laba ditahan', '3-2000', ['equity'], false],
        'current_profit' => ['Laba tahun berjalan', '3-3000', ['equity'], false],
        'opening_equity' => ['Modal awal (lawan saldo awal)', '3-1000', ['equity'], false],
    ];
}