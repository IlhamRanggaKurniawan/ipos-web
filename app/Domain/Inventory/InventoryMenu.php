<?php

namespace App\Domain\Inventory;

use Illuminate\Support\Facades\Gate;

final class InventoryMenu
{
    public static function tabs(): array
    {
        $tabs = [];

        if (Gate::allows('inventory.stock_position.view')) {
            $tabs[] = ['slug' => 'stock-position', 'title' => 'Posisi Stok', 'href' => route('inventory.stock-position.index')];
        }

        if (Gate::allows('inventory.opening_stock.view')) {
            $tabs[] = ['slug' => 'opening-stocks', 'title' => 'Saldo Awal', 'href' => route('inventory.opening-stocks.index')];
        }

        foreach (StockDocuments::KINDS as $kind => $cfg) {
            if (Gate::allows("inventory.{$cfg['form']}.view")) {
                $tabs[] = ['slug' => $kind, 'title' => $cfg['label'], 'href' => route('inventory.documents.index', $kind)];
            }
        }

        if (Gate::allows('master.stock_card.view')) {
            $tabs[] = ['slug' => 'stock-card', 'title' => 'Kartu Stok', 'href' => route('inventory.stock-card.index')];
        }

        if (Gate::allows('inventory.stock_minimum.view')) {
            $tabs[] = ['slug' => 'stock-minimum', 'title' => 'Stok Minimum', 'href' => route('inventory.stock-minimum.index')];
        }

        if (Gate::allows('inventory.stock_mutation.view')) {
            $tabs[] = ['slug' => 'stock-mutation', 'title' => 'Mutasi Stok', 'href' => route('inventory.stock-mutation.index')];
        }

        return $tabs;
    }
}
