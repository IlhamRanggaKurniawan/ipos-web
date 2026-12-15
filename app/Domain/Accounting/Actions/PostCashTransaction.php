<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\CashTransaction;
use App\Domain\Accounting\PostableAccounts;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\StockLedger;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

final class PostCashTransaction
{
    private const LABELS = ['in' => 'Kas masuk', 'out' => 'Kas keluar', 'transfer' => 'Transfer kas'];

    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private PostJournal $journal,
    ) {}

    public function handle(string $type, array $data, ?CashTransaction $doc = null): CashTransaction
    {
        return DB::transaction(function () use ($type, $data, $doc) {
            if ($doc && $doc->type !== $type) {
                StockLedger::fail('Jenis transaksi kas tidak sesuai.', 'type');
            }

            $from = Account::query()->find((int) $data['account_from']);
            $to = Account::query()->find((int) $data['account_to']);

            if (! $from || ! $to) {
                StockLedger::fail('Akun tidak ditemukan pada perusahaan ini.', 'account_from');
            }

            if ($from->id === $to->id) {
                StockLedger::fail('Akun asal dan tujuan tidak boleh sama.', 'account_to');
            }

            $this->assertAccounts($type, $from, $to);

            $amount = Decimal::round((string) $data['amount'], 2);

            if (bccomp($amount, '0', 2) <= 0) {
                StockLedger::fail('Jumlah harus lebih dari 0.', 'amount');
            }

            if ($doc) {
                $this->unpost->handle('cash_transaction', $doc->id); // hanya jurnal; tidak ada stok
            }

            $doc ??= new CashTransaction();
            $doc->fill([
                'date' => $data['date'],
                'type' => $type,
                'account_from' => $from->id,
                'account_to' => $to->id,
                'amount' => $amount,
                'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle("cash_{$type}", null, $data['date']);
            }

            $doc->save();

            // account_to didebit, account_from dikredit (BR-13).
            $this->journal->handle($doc->date, [
                ['account_id' => $to->id, 'debit' => $amount],
                ['account_id' => $from->id, 'credit' => $amount],
            ], 'cash_transaction', $doc->id, self::LABELS[$type].' '.$doc->number);

            return $doc;
        });
    }

    public function cancel(CashTransaction $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->unpost->handle('cash_transaction', $doc->id);
            $doc->delete();
        });
    }

    private function assertAccounts(string $type, Account $from, Account $to): void
    {
        $control = PostableAccounts::controlIds();

        foreach ([$from, $to] as $account) {
            if (in_array($account->id, $control, true)) {
                StockLedger::fail("Akun {$account->code} adalah akun kendali buku bantu (piutang/hutang/persediaan); gunakan dokumen penjualan, pembelian, pembayaran, atau stok.", 'account_from');
            }
        }

        match ($type) {
            'in' => $to->is_cash && ! $from->is_cash
                ?: StockLedger::fail('Kas masuk: akun tujuan harus akun kas/bank dan akun sumber bukan akun kas/bank (perpindahan antar kas memakai Transfer Kas).', 'account_to'),
            'out' => $from->is_cash && ! $to->is_cash
                ?: StockLedger::fail('Kas keluar: akun asal harus akun kas/bank dan akun tujuan bukan akun kas/bank (perpindahan antar kas memakai Transfer Kas).', 'account_from'),
            'transfer' => $from->is_cash && $to->is_cash
                ?: StockLedger::fail('Transfer kas: kedua akun harus akun kas/bank.', 'account_to'),
        };
    }
}