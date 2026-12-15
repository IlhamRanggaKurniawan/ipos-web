<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Actions\ReverseJournal;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\SerialLedger;

final class UnpostSource
{
    public function __construct(private ReverseStockMovement $stock, private ReverseJournal $journals) {}

    /** Wajib di dalam transaksi. Ditolak bila pembatalan membuat stok negatif (BR-06). */
    public function handle(string $sourceType, int $sourceId): void
    {
        SerialLedger::unpost($sourceType, $sourceId); // sebelum stok dibalik: serial yang sudah berpindah menolak pembatalan

        foreach (StockMovement::query()->activeFor($sourceType, $sourceId)->orderByDesc('id')->get() as $movement) {
            $this->stock->handle($movement);
        }

        foreach (Journal::query()->activeFor($sourceType, $sourceId)->get() as $journal) {
            $this->journals->handle($journal);
        }
    }
}