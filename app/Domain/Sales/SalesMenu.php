<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\Gate;

final class SalesMenu
{
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('sales.pos.view')) {
            $tabs[] = ['slug' => 'pos', 'title' => 'Kasir', 'href' => route('sales.pos.index')];
            $tabs[] = ['slug' => 'pos-history', 'title' => 'Riwayat Kasir', 'href' => route('sales.pos.history')];
        }

        if (Gate::allows('sales.sale_order.view')) {
            $tabs[] = ['slug' => 'orders', 'title' => 'Pesanan Jual', 'href' => route('sales.orders.index')];
        }

        if (Gate::allows('sales.sale_return.view')) {
            $tabs[] = ['slug' => 'returns', 'title' => 'Retur Jual', 'href' => route('sales.returns.index')];
        }

        if (Gate::allows('sales.receivable_payment.view')) {
            $tabs[] = ['slug' => 'receipts', 'title' => 'Pembayaran Piutang', 'href' => route('sales.receipts.index')];
        }

        if (Gate::allows('sales.receivable.view')) {
            $tabs[] = ['slug' => 'receivables', 'title' => 'Piutang Beredar', 'href' => route('sales.receivables.index')];
        }

        if (Gate::allows('sales.price_history.view')) {
            $tabs[] = ['slug' => 'price-history', 'title' => 'Riwayat Harga Jual', 'href' => route('sales.price-history.index')];
        }

        return $tabs;
    }
}
