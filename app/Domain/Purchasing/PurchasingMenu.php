<?php

namespace App\Domain\Purchasing;

use Illuminate\Support\Facades\Gate;

final class PurchasingMenu
{
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('purchasing.purchase.view')) {
            $tabs[] = ['slug' => 'purchases', 'title' => 'Pembelian', 'href' => route('purchasing.documents.index', 'purchases')];
        }

        if (Gate::allows('purchasing.purchase_order.view')) {
            $tabs[] = ['slug' => 'orders', 'title' => 'Pesanan Beli', 'href' => route('purchasing.orders.index')];
        }

        if (Gate::allows('purchasing.purchase_return.view')) {
            $tabs[] = ['slug' => 'returns', 'title' => 'Retur Beli', 'href' => route('purchasing.documents.index', 'returns')];
        }

        if (Gate::allows('purchasing.payable_payment.view')) {
            $tabs[] = ['slug' => 'payments', 'title' => 'Pembayaran Hutang', 'href' => route('purchasing.payments.index')];
        }

        if (Gate::allows('purchasing.payable.view')) {
            $tabs[] = ['slug' => 'payables', 'title' => 'Hutang Beredar', 'href' => route('purchasing.payables.index')];
        }

        if (Gate::allows('purchasing.price_history.view')) {
            $tabs[] = ['slug' => 'price-history', 'title' => 'Riwayat Harga Beli', 'href' => route('purchasing.price-history.index')];
        }

        return $tabs;
    }
}
