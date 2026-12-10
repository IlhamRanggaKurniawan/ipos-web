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

        if (Gate::allows('purchasing.purchase_return.view')) {
            $tabs[] = ['slug' => 'returns', 'title' => 'Retur Beli', 'href' => route('purchasing.documents.index', 'returns')];
        }

        return $tabs;
    }
}