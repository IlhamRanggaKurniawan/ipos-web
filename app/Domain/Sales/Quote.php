<?php

namespace App\Domain\Sales;

use App\Domain\Master\Actions\ResolveSellPrice;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Item;
use App\Support\Decimal;

final class Quote
{
    /** BR-02: harga menurut mode harga, level dari grup pelanggan. BR-03: diskon bertingkat bawaan dari master item. */
    public static function for(Item $item, int $unitId, string $qty, ?int $customerId): array
    {
        $groupId = $customerId ? Customer::query()->whereKey($customerId)->value('group_id') : null;
        $level = (int) ($groupId ? CustomerGroup::query()->whereKey($groupId)->value('level') : 1) ?: 1;

        $price = app(ResolveSellPrice::class)->handle($item, $unitId, $qty, $level);

        return [
            'price' => Decimal::trim($price),
            'disc1' => Decimal::trim($item->disc1),
            'disc2' => Decimal::trim($item->disc2),
            'disc3' => Decimal::trim($item->disc3),
        ];
    }
}