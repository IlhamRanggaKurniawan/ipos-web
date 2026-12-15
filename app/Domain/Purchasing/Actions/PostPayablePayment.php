<?php

namespace App\Domain\Purchasing\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\StockLedger;
use App\Domain\Purchasing\Models\Payable;
use App\Domain\Purchasing\Models\PayablePayment;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

final class PostPayablePayment
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?PayablePayment $doc = null): PayablePayment
    {
        return DB::transaction(function () use ($data, $doc) {
            $method = $data['payment_method'];

            if ($method === 'credit') {
                StockLedger::fail('Metode kredit tidak dapat dipakai untuk membayar hutang.', 'payment_method');
            }

            if (PaymentMethods::needsBank($method) && empty($data['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk kartu debit/kredit.', 'bank_id');
            }

            $allocations = $this->normalize($data['allocations']);

            if ($doc) {
                $this->release($doc);
            }

            $payables = Payable::query()->whereIn('id', array_keys($allocations))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($payables->count() !== count($allocations)) {
                StockLedger::fail('Hutang yang dibayar tidak ditemukan.', 'allocations');
            }

            $total = '0.00';

            foreach ($allocations as $payableId => $amount) {
                $payable = $payables[$payableId];

                if ((int) $payable->supplier_id !== (int) $data['supplier_id']) {
                    StockLedger::fail('Hutang yang dibayar harus milik supplier yang dipilih.', 'allocations');
                }

                $outstanding = $payable->outstanding();

                if (bccomp($amount, $outstanding, 2) > 0) {
                    $number = Purchase::query()->whereKey($payable->purchase_id)->value('number')
                        ?? \App\Domain\Accounting\Models\OpeningPayable::query()->whereKey($payable->opening_payable_id)->value('number');
                    StockLedger::fail("Pembayaran {$amount} melebihi sisa hutang faktur {$number} ({$outstanding}).", 'allocations');
                }

                $total = bcadd($total, $amount, 2);
            }

            $doc ??= new PayablePayment();
            $doc->fill([
                'date' => $data['date'],
                'supplier_id' => (int) $data['supplier_id'],
                'payment_method' => $method,
                'bank_id' => PaymentMethods::needsBank($method) ? (int) $data['bank_id'] : null,
                'total' => $total,
                'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('payable_payment', null, $data['date']);
            }

            $doc->save();

            foreach ($allocations as $payableId => $amount) {
                $doc->allocations()->create(['payable_id' => $payableId, 'amount' => $amount]);

                $payable = $payables[$payableId];
                $payable->paid = bcadd($payable->paid, $amount, 2);
                $payable->save();
            }

            $this->journal->handle($doc->date, [
                ['account_id' => AccountSetting::idFor('payable'), 'debit' => $total],
                ['account_id' => PaymentMethods::accountId($method, $doc->bank_id), 'credit' => $total],
            ], 'payable_payment', $doc->id, 'Pembayaran hutang '.$doc->number);

            return $doc;
        });
    }

    public function cancel(PayablePayment $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->release($doc);
            $doc->delete();
        });
    }

    /** Mengembalikan hutang yang dibayar dan membalik jurnalnya. */
    private function release(PayablePayment $doc): void
    {
        $allocations = $doc->allocations()->get();

        $payables = Payable::query()->whereIn('id', $allocations->pluck('payable_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($allocations as $allocation) {
            $payable = $payables[$allocation->payable_id];
            $payable->paid = bcsub($payable->paid, $allocation->amount, 2);
            $payable->save();
        }

        $this->unpost->handle('payable_payment', $doc->id); // hanya jurnal; tidak ada stok
        $doc->allocations()->delete();
    }

    /** @return array<int, string> payable_id => jumlah (> 0), tanpa duplikat */
    private function normalize(array $input): array
    {
        $out = [];

        foreach ($input as $row) {
            $amount = Decimal::round((string) $row['amount'], 2);

            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            $id = (int) $row['payable_id'];

            if (isset($out[$id])) {
                StockLedger::fail('Faktur yang sama tidak boleh dialokasikan dua kali.', 'allocations');
            }

            $out[$id] = $amount;
        }

        if ($out === []) {
            StockLedger::fail('Isi jumlah pembayaran minimal untuk satu faktur.', 'allocations');
        }

        ksort($out);

        return $out;
    }
}