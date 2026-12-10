<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Master\Models\Bank;

final class PaymentMethods
{
    public const LABELS = ['cash' => 'Tunai', 'credit' => 'Kredit', 'debit' => 'Kartu debit', 'credit_card' => 'Kartu kredit'];

    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    public static function options(): array
    {
        return array_map(
            fn ($v, $l) => ['value' => $v, 'label' => $l],
            array_keys(self::LABELS),
            array_values(self::LABELS),
        );
    }

    public static function needsBank(string $method): bool
    {
        return in_array($method, ['debit', 'credit_card'], true);
    }

    /** Akun kas/bank untuk metode non-kredit. Kredit (hutang/piutang) ditangani pemanggil. */
    public static function accountId(string $method, ?int $bankId): int
    {
        if ($method === 'cash') {
            return AccountSetting::idFor('cash');
        }

        $bankAccount = $bankId ? Bank::query()->whereKey($bankId)->value('account_id') : null;

        return (int) ($bankAccount ?? AccountSetting::idFor('bank'));
    }
}