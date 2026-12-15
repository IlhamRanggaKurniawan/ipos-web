<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\OpeningPayable;
use App\Domain\Accounting\Models\OpeningReceivable;
use App\Domain\Inventory\StockLedger;
use App\Domain\Purchasing\Models\Payable;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Hutang awal (kind=payable) dan piutang awal (kind=receivable): baris buku bantu tanpa faktur, plus jurnal lawan Modal Awal. */
final class SaveOpeningDebt
{
    public function __construct(private NextDocumentNumber $numbers, private PostJournal $journal, private ReverseJournal $reverse) {}

    public function handle(string $kind, array $data, ?Model $doc = null): Model
    {
        return DB::transaction(function () use ($kind, $data, $doc) {
            $cfg = $this->config($kind);
            $amount = Decimal::round((string) $data['amount'], 2);

            if (bccomp($amount, '0', 2) <= 0) {
                StockLedger::fail('Jumlah harus lebih dari 0.', 'amount');
            }

            if ($data['due_date'] < $data['date']) {
                StockLedger::fail('Jatuh tempo tidak boleh sebelum tanggal.', 'due_date');
            }

            $ledger = $doc ? $this->lockLedger($kind, $doc) : null;

            if ($doc) {
                $this->assertUntouched($ledger);
                $this->unpost($kind, $doc);
            }

            $doc ??= new ($cfg['model'])();
            $doc->fill([
                'date' => $data['date'],
                'due_date' => $data['due_date'],
                $cfg['party'] => (int) $data[$cfg['party']],
                'reference' => $data['reference'] ?? null,
                'amount' => $amount,
                'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle("opening_{$kind}", null, $data['date']);
            }

            $doc->save();

            ($ledger ?? new ($cfg['ledger'])())->fill([
                $cfg['fk'] => $doc->id,
                $cfg['party'] => $doc->{$cfg['party']},
                'due_date' => $doc->due_date->toDateString(),
                'amount' => $amount,
            ])->save();

            $control = AccountSetting::idFor($kind);
            $equity = AccountSetting::idFor('opening_equity');
            $payable = $kind === 'payable';

            $this->journal->handle($doc->date, [
                ['account_id' => $payable ? $equity : $control, 'debit' => $amount],
                ['account_id' => $payable ? $control : $equity, 'credit' => $amount],
            ], "opening_{$kind}", $doc->id, $cfg['label'].' '.$doc->number);

            return $doc;
        });
    }

    public function cancel(string $kind, Model $doc): void
    {
        DB::transaction(function () use ($kind, $doc) {
            $ledger = $this->lockLedger($kind, $doc);
            $this->assertUntouched($ledger);
            $this->unpost($kind, $doc);
            $ledger?->delete();
            $doc->delete();
        });
    }

    private function unpost(string $kind, Model $doc): void
    {
        foreach (Journal::query()->activeFor("opening_{$kind}", $doc->id)->get() as $journal) {
            $this->reverse->handle($journal);
        }
    }

    private function lockLedger(string $kind, Model $doc): ?Model
    {
        $cfg = $this->config($kind);

        return $cfg['ledger']::query()->where($cfg['fk'], $doc->id)->lockForUpdate()->first();
    }

    private function assertUntouched(?Model $ledger): void
    {
        if ($ledger && (bccomp((string) $ledger->paid, '0', 2) > 0 || bccomp((string) $ledger->returned, '0', 2) > 0)) {
            StockLedger::fail('Saldo ini sudah ada pembayarannya; batalkan pembayaran terlebih dahulu.', 'amount');
        }
    }

    private function config(string $kind): array
    {
        return match ($kind) {
            'payable' => ['model' => OpeningPayable::class, 'ledger' => Payable::class, 'fk' => 'opening_payable_id', 'party' => 'supplier_id', 'label' => 'Hutang awal'],
            'receivable' => ['model' => OpeningReceivable::class, 'ledger' => Receivable::class, 'fk' => 'opening_receivable_id', 'party' => 'customer_id', 'label' => 'Piutang awal'],
        };
    }
}
