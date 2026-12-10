<?php

namespace App\Domain\Purchasing\Actions;

use App\Domain\Settings\Models\NumberSequence;

final class ProvisionPurchasing
{
    private const SEQUENCES = ['purchase' => 'BL', 'purchase_return' => 'RB', 'payable_payment' => 'BH'];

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
