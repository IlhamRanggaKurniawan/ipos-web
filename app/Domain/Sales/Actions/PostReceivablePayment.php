<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\StockLedger;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Sales\Models\ReceivablePayment;
use App\Domain\Sales\Models\Sale;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

final class PostReceivablePayment
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?ReceivablePayment $doc = null): ReceivablePayment
    {
        return DB::transaction(function () use ($data, $doc) {
            $method = $data['payment_method'];

            if ($method === 'credit') {
                StockLedger::fail('Metode kredit tidak dapat dipakai untuk membayar piutang.', 'payment_method');
            }

            if (PaymentMethods::needsBank($method) && empty($data['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk kartu debit/kredit.', 'bank_id');
            }

            $allocations = $this->normalize($data['allocations']);

            if ($doc) {
                $this->release($doc);
            }

            $receivables = Receivable::query()->whereIn('id', array_keys($allocations))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($receivables->count() !== count($allocations)) {
                StockLedger::fail('Piutang yang dibayar tidak ditemukan.', 'allocations');
            }

            $total = '0.00';

            foreach ($allocations as $receivableId => $amount) {
                $receivable = $receivables[$receivableId];

                if ((int) $receivable->customer_id !== (int) $data['customer_id']) {
                    StockLedger::fail('Piutang yang dibayar harus milik pelanggan yang dipilih.', 'allocations');
                }

                $outstanding = $receivable->outstanding();

                if (bccomp($amount, $outstanding, 2) > 0) {
                    $number = Sale::query()->whereKey($receivable->sale_id)->value('number')
                        ?? \App\Domain\Accounting\Models\OpeningReceivable::query()->whereKey($receivable->opening_receivable_id)->value('number');
                    StockLedger::fail("Pembayaran {$amount} melebihi sisa piutang faktur {$number} ({$outstanding}).", 'allocations');
                }

                $total = bcadd($total, $amount, 2);
            }

            $doc ??= new ReceivablePayment();
            $doc->fill([
                'date' => $data['date'],
                'customer_id' => (int) $data['customer_id'],
                'payment_method' => $method,
                'bank_id' => PaymentMethods::needsBank($method) ? (int) $data['bank_id'] : null,
                'total' => $total,
                'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('receivable_payment', null, $data['date']);
            }

            $doc->save();

            foreach ($allocations as $receivableId => $amount) {
                $doc->allocations()->create(['receivable_id' => $receivableId, 'amount' => $amount]);

                $receivable = $receivables[$receivableId];
                $receivable->paid = bcadd($receivable->paid, $amount, 2);
                $receivable->save();
            }

            $this->journal->handle($doc->date, [
                ['account_id' => PaymentMethods::accountId($method, $doc->bank_id), 'debit' => $total],
                ['account_id' => AccountSetting::idFor('receivable'), 'credit' => $total],
            ], 'receivable_payment', $doc->id, 'Pembayaran piutang '.$doc->number);

            return $doc;
        });
    }

    public function cancel(ReceivablePayment $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->release($doc);
            $doc->delete();
        });
    }

    private function release(ReceivablePayment $doc): void
    {
        $allocations = $doc->allocations()->get();

        $receivables = Receivable::query()->whereIn('id', $allocations->pluck('receivable_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($allocations as $allocation) {
            $receivable = $receivables[$allocation->receivable_id];
            $receivable->paid = bcsub($receivable->paid, $allocation->amount, 2);
            $receivable->save();
        }

        $this->unpost->handle('receivable_payment', $doc->id); // hanya jurnal; tidak ada stok
        $doc->allocations()->delete();
    }

    /** @return array<int, string> receivable_id => jumlah (> 0), tanpa duplikat */
    private function normalize(array $input): array
    {
        $out = [];

        foreach ($input as $row) {
            $amount = Decimal::round((string) $row['amount'], 2);

            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            $id = (int) $row['receivable_id'];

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