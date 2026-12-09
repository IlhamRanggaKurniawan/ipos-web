<?php

namespace App\Domain\Inventory\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class CancelStockDocument
{
    public function __construct(private UnpostSource $unpost) {}

    public function handle(Model $doc, string $sourceType): void
    {
        DB::transaction(function () use ($doc, $sourceType) {
            $this->unpost->handle($sourceType, $doc->id); // ditolak bila membuat stok negatif (BR-06)
            $doc->delete();
        });
    }
}