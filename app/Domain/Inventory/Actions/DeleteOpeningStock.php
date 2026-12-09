<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\OpeningStock;
use Illuminate\Support\Facades\DB;

final class DeleteOpeningStock
{
    public function __construct(private SaveOpeningStock $opening) {}

    public function handle(OpeningStock $row): void
    {
        DB::transaction(function () use ($row) {
            $this->opening->unpost($row); // ditolak bila stoknya sudah terpakai (BR-06)
            $row->delete();
        });
    }
}