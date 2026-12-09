<?php

namespace App\Domain\Master\Actions;

use App\Domain\Master\Models\ItemUnit;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

final class ConvertToBaseQty
{
    /** qty_base = qty x conversion. Contoh: 1,5 dus (isi 40) = 60 pcs. */
    public function handle(int $itemId, int $unitId, string $qty): string
    {
        $unit = ItemUnit::query()->where('item_id', $itemId)->where('unit_id', $unitId)->first();

        if (! $unit) {
            throw ValidationException::withMessages(['unit_id' => 'Satuan tidak terdaftar pada item ini.']);
        }

        return Decimal::mul($qty, $unit->conversion, 4);
    }
}