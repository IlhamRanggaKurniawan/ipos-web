<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\OpeningBalance;
use App\Domain\Accounting\PostableAccounts;
use App\Domain\Inventory\StockLedger;
use App\Support\Decimal;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Saldo awal akun: satu jurnal "opening_balance" per perusahaan; selisihnya masuk akun Modal Awal.
 * Akun piutang/hutang/persediaan tidak termasuk: saldo awalnya datang dari Hutang Awal, Piutang Awal, dan Saldo Awal Stok.
 */
final class SaveOpeningBalances
{
    public function __construct(private PostJournal $journal, private ReverseJournal $reverse) {}

    /** @param array{as_of:string, lines:array<int, array{account_id:int, debit?:string, credit?:string}>} $data */
    public function handle(array $data): void
    {
        DB::transaction(function () use ($data) {
            $allowed = PostableAccounts::forManual()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $equityId = AccountSetting::idFor('opening_equity');
            $rows = [];

            foreach ($data['lines'] as $line) {
                $accountId = (int) $line['account_id'];
                $debit = Decimal::round((string) ($line['debit'] ?? 0), 2);
                $credit = Decimal::round((string) ($line['credit'] ?? 0), 2);

                if (bccomp($debit, '0', 2) === 0 && bccomp($credit, '0', 2) === 0) {
                    continue;
                }

                if (bccomp($debit, '0', 2) < 0 || bccomp($credit, '0', 2) < 0) {
                    StockLedger::fail('Saldo awal tidak boleh negatif.', 'lines');
                }

                if (bccomp($debit, '0', 2) > 0 && bccomp($credit, '0', 2) > 0) {
                    StockLedger::fail('Isi debit atau kredit saja pada satu akun.', 'lines');
                }

                if ($accountId === $equityId) {
                    StockLedger::fail('Akun Modal Awal terisi otomatis sebagai penyeimbang; jangan diisi manual.', 'lines');
                }

                if (! in_array($accountId, $allowed, true)) {
                    StockLedger::fail('Akun piutang, hutang, dan persediaan memakai Piutang Awal, Hutang Awal, dan Saldo Awal Stok; akun induk tidak boleh diisi.', 'lines');
                }

                if (isset($rows[$accountId])) {
                    StockLedger::fail('Satu akun hanya boleh muncul sekali.', 'lines');
                }

                $rows[$accountId] = ['account_id' => $accountId, 'debit' => $debit, 'credit' => $credit];
            }

            // Buang saldo lama dan jurnalnya (dibalik), lalu catat ulang.
            foreach (Journal::query()->activeFor('opening_balance', CurrentCompany::id())->get() as $old) {
                $this->reverse->handle($old);
            }

            OpeningBalance::query()->get()->each->delete();

            if ($rows === []) {
                return;
            }

            $debit = '0.00';
            $credit = '0.00';
            $lines = [];

            foreach ($rows as $row) {
                OpeningBalance::create($row + ['as_of' => $data['as_of']]);
                $debit = bcadd($debit, $row['debit'], 2);
                $credit = bcadd($credit, $row['credit'], 2);
                $lines[] = $row + ['memo' => 'Saldo awal'];
            }

            $diff = bcsub($debit, $credit, 2);

            if (bccomp($diff, '0', 2) !== 0) {
                $lines[] = [
                    'account_id' => $equityId,
                    'debit' => bccomp($diff, '0', 2) < 0 ? ltrim($diff, '-') : '0',
                    'credit' => bccomp($diff, '0', 2) > 0 ? $diff : '0',
                    'memo' => 'Penyeimbang saldo awal',
                ];
            }

            $this->journal->handle($data['as_of'], $lines, 'opening_balance', CurrentCompany::id(), 'Saldo awal akun');
        });
    }
}
