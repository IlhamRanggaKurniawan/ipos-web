<?php

namespace App\Domain\Master\Actions;

use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemLevelPrice;
use App\Domain\Master\Models\ItemPriceTier;
use App\Domain\Master\Models\ItemUnit;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

final class ResolveSellPrice
{
    /**
     * @param string   $qty   kuantitas pada baris transaksi (dalam $unitId), penentu tangga harga
     * @param int|null $level level dari grup pelanggan; null dianggap level 1
     */
    public function handle(Item $item, int $unitId, string $qty, ?int $level = null): string
    {
        $unit = ItemUnit::query()->where('item_id', $item->id)->where('unit_id', $unitId)->first();

        if (! $unit) {
            throw ValidationException::withMessages(['unit_id' => 'Satuan tidak terdaftar pada item ini.']);
        }

        $price = match ($item->price_mode) {
            'single' => $this->single($item, $unit),
            'unit' => $unit->sell_price,
            'qty_tier' => $this->tier($item, $unitId, $qty),
            'level' => $this->level($item, $unitId, $level ?? 1),
        };

        return $price ?? throw ValidationException::withMessages(['price' => "Harga jual item {$item->code} belum diatur."]);
    }

    private function single(Item $item, ItemUnit $unit): ?string
    {
        $base = ItemUnit::query()->where('item_id', $item->id)->where('unit_id', $item->base_unit_id)->first();

        return $base?->sell_price === null ? null : Decimal::mul($base->sell_price, $unit->conversion, 2);
    }

    private function tier(Item $item, int $unitId, string $qty): ?string
    {
        $tiers = ItemPriceTier::query()->where('item_id', $item->id)->where('unit_id', $unitId)
            ->orderByRaw('up_to_qty asc nulls last')->get();

        foreach ($tiers as $tier) {
            if ($tier->up_to_qty === null || Decimal::cmp($qty, $tier->up_to_qty) <= 0) {
                return $tier->price;
            }
        }

        return null;
    }

    /** Bila level pelanggan tidak punya harga, jatuh ke level 1. */
    private function level(Item $item, int $unitId, int $level): ?string
    {
        $prices = ItemLevelPrice::query()->where('item_id', $item->id)->where('unit_id', $unitId)
            ->whereIn('level', array_unique([$level, 1]))->pluck('price', 'level');

        return $prices[$level] ?? $prices[1] ?? null;
    }
}