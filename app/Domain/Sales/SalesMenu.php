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

        return $tabs;
    }
}
