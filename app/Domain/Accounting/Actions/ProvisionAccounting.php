<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\AccountingDefaults;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Settings\Models\NumberSequence;

final class ProvisionAccounting
{
    public function handle(): void
    {
        $idByCode = [];

        foreach (AccountingDefaults::ACCOUNTS as [$code, $name, $type, $normal, $isCash]) {
            $idByCode[$code] = Account::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'normal_balance' => $normal,
                'is_cash' => $isCash,
                'is_system' => true,
            ])->id;
        }

        foreach (AccountingDefaults::SETTINGS as $key => [, $code]) {
            AccountSetting::query()->firstOrCreate(['key' => $key], ['account_id' => $idByCode[$code]]);
        }

        $sequences = [
            'journal' => ['JRN', null],
            'cash_in' => ['KM', null],
            'cash_out' => ['KK', null],
            'cash_transfer' => ['TK', null],
            'opening_payable' => ['HA', null],
            'opening_receivable' => ['PA', null],
            'sale_order' => ['SO', null],
            'purchase_order' => ['PO', null],
        ];

        foreach ($sequences as $docType => [$prefix]) {
            NumberSequence::query()->firstOrCreate(
                ['doc_type' => $docType, 'department_id' => null],
                ['format' => "{$prefix}/[BLNTHN]/[CNT]", 'digits' => 5],
            );
        }
    }
}
