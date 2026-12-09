<?php

namespace App\Domain\Master\Actions;

use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteItem
{
    public function handle(Item $item): void
    {
        if ($item->isInUse()) {
            throw ValidationException::withMessages(['delete' => 'Item masih dipakai dan tidak dapat dihapus.']);
        }

        DB::transaction(function () use ($item) {
            // Barcode dilepas agar bisa dipakai item baru; nilai lama tetap ada di audit_logs.
            ItemUnit::query()->where('item_id', $item->id)->get()->each(function ($u) {
                $u->update(['barcode' => null]);
            });

            $item->delete();
        });
    }
}