<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Settings\Models\NumberSequence;

final class ProvisionInventory
{
    private const SEQUENCES = [
        'stock_adjustment_in' => 'IM',
        'stock_adjustment_out' => 'IK',
        'stock_opname' => 'SO',
        'stock_transfer' => 'TG',
    ];

    public function handle(): void
    {
        foreach (self::SEQUENCES as $docType => $prefix) {
            NumberSequence::query()->firstOrCreate(
                ['doc_type' => $docType, 'department_id' => null],
                ['format' => "{$prefix}/[BLNTHN]/[CNT]", 'digits' => 5],
            );
        }
    }
}