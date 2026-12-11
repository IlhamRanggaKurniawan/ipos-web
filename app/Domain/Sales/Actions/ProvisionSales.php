<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Settings\Models\NumberSequence;

final class ProvisionSales
{
    private const SEQUENCES = ['sale' => 'PJ', 'pos_sale' => 'KS'];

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
