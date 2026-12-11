<?php

namespace App\Domain\Sales;

use Illuminate\Support\Facades\Gate;

final class SalesMenu
{
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('sales.sale.view')) {
            $tabs[] = ['slug' => 'sales', 'title' => 'Penjualan', 'href' => route('sales.documents.index')];
        }

        return $tabs;
    }
}