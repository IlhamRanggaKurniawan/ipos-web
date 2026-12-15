<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountSetting;
use Illuminate\Support\Collection;

final class PostableAccounts
{
    /** Akun kendali buku bantu: hanya boleh berubah lewat dokumennya. */
    public static function controlIds(): array
    {
        return array_map(fn (string $key) => AccountSetting::idFor($key), ['receivable', 'payable', 'inventory']);
    }

    /** Akun yang boleh dijurnal manual: bukan induk dan bukan akun kendali. $cash: true/false menyaring akun kas/bank. */
    public static function forManual(?bool $cash = null): Collection
    {
        $parents = Account::query()->whereNotNull('parent_id')->pluck('parent_id')->unique()->all();

        return Account::query()
            ->whereNotIn('id', array_merge(self::controlIds(), $parents))
            ->when($cash !== null, fn ($q) => $q->where('is_cash', $cash))
            ->orderBy('code')->get(['id', 'code', 'name', 'type', 'is_cash']);
    }
}   