<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalLine;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class SaveAccount
{
    public function handle(array $data, ?Account $account = null): Account
    {
        $data['is_cash'] = (bool) ($data['is_cash'] ?? false);
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($data['is_cash'] && $data['type'] !== 'asset') {
            $this->fail('is_cash', 'Hanya akun bertipe Aset yang dapat ditandai akun kas/bank.');
        }

        if ($parentId !== null) {
            if ($account && $this->createsLoop($account->id, $parentId)) {
                $this->fail('parent_id', 'Induk akun tidak boleh membentuk siklus.');
            }

            if (JournalLine::query()->where('account_id', $parentId)->exists()) {
                $this->fail('parent_id', 'Akun induk sudah memiliki transaksi jurnal.');
            }
        }

        if ($account) {
            $changed = $account->type !== $data['type'] || $account->normal_balance !== $data['normal_balance'];

            if ($changed && ($account->is_system || $account->hasJournalLines())) {
                $this->fail('type', 'Tipe dan saldo normal tidak dapat diubah untuk akun sistem atau akun yang sudah punya jurnal.');
            }
        }

        $account ??= new Account();
        $account->fill(Arr::only($data, ['code', 'name', 'type', 'normal_balance', 'parent_id', 'is_cash']))->save();

        return $account;
    }

    private function createsLoop(int $accountId, int $parentId): bool
    {
        $seen = [];
        $current = $parentId;

        while ($current !== null && ! isset($seen[$current])) {
            if ($current === $accountId) {
                return true;
            }

            $seen[$current] = true;
            $parent = Account::query()->whereKey($current)->value('parent_id');
            $current = $parent === null ? null : (int) $parent;
        }

        return false;
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}