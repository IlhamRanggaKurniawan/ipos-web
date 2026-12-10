<?php

namespace App\Domain\Purchasing\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Actions\ReceiveStock;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\StockDocumentLines;
use App\Domain\Inventory\StockLedger;
use App\Domain\Purchasing\Models\Payable;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\PurchaseCalculator;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Domain\Settings\GeneralSettings;
use Illuminate\Support\Facades\DB;

final class PostPurchase
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ReceiveStock $receive,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?Purchase $doc = null): Purchase
    {
        return DB::transaction(function () use ($data, $doc) {
            $method = $data['payment_method'];
            $deptId = (int) $data['department_id'];

            if (PaymentMethods::needsBank($method) && empty($data['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk kartu debit/kredit.', 'bank_id');
            }

            $lines = StockDocumentLines::resolve($data['lines'], unique: false); // urut item_id (anti-deadlock)
            $calc = PurchaseCalculator::compute($lines, (string) ($data['discount'] ?? '0'), GeneralSettings::decimalDigits());

            if ($doc) {
                $this->release($doc);
            }

            $doc ??= new Purchase();
            $doc->fill([
                'date' => $data['date'],
                'supplier_id' => (int) $data['supplier_id'],
                'department_id' => $deptId,
                'supplier_invoice' => $data['supplier_invoice'] ?? null,
                'subtotal' => $calc['subtotal'],
                'discount' => $calc['discount'],
                'total' => $calc['total'],
                'payment_method' => $method,
                'bank_id' => PaymentMethods::needsBank($method) ? (int) $data['bank_id'] : null,
                'memo' => $data['memo'] ?? null,
            ]);

            // BR-08: jatuh tempo = tanggal + N hari (pengaturan 0-100)
            $days = isset($data['due_days']) && $data['due_days'] !== '' ? (int) $data['due_days'] : GeneralSettings::defaultDueDays();
            $doc->due_date = $method === 'credit' ? $doc->date->copy()->addDays($days)->toDateString() : null;

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('purchase', $deptId, $data['date']);
            }

            $doc->save();

            foreach ($lines as $i => $l) {
                $row = $calc['rows'][$i];
                $in = $l['input'];

                $line = $doc->lines()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'price' => $in['price'],
                    'disc1' => $in['disc1'] ?? 0,
                    'disc2' => $in['disc2'] ?? 0,
                    'disc3' => $in['disc3'] ?? 0,
                    'net' => $row['net'],
                    'cost' => $row['cost'],
                    'unit_cost' => $row['unit_cost'],
                ]);

                $this->receive->handle(
                    $l['item_id'], $deptId, $doc->date, $l['qty_base'], $row['unit_cost'], 'purchase', $doc->id, $line->id,
                );
            }

            $this->postJournal($doc);

            if ($method === 'credit' && bccomp($doc->total, '0', 2) > 0) {
                Payable::create([
                    'purchase_id' => $doc->id,
                    'supplier_id' => $doc->supplier_id,
                    'due_date' => $doc->due_date,
                    'amount' => $doc->total,
                ]);
            }

            return $doc;
        });
    }

    public function cancel(Purchase $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->release($doc);
            $doc->delete();
        });
    }

    /** Membalik stok, jurnal, dan hutang pembelian ini. Ditolak bila stok negatif, sudah dibayar, atau sudah diretur. */
    private function release(Purchase $doc): void
    {
        $payable = Payable::query()->where('purchase_id', $doc->id)->lockForUpdate()->first();

        if ($payable && (bccomp($payable->paid, '0', 2) > 0 || bccomp($payable->returned, '0', 2) > 0)) {
            StockLedger::fail('Hutang pembelian ini sudah dibayar atau dipotong retur; batalkan pembayaran/retur tersebut terlebih dahulu.', 'purchase');
        }

        if (PurchaseReturn::query()->where('purchase_id', $doc->id)->exists()) {
            StockLedger::fail('Pembelian ini sudah memiliki retur beli; batalkan retur terlebih dahulu.', 'purchase');
        }

        $this->unpost->handle('purchase', $doc->id); // ditolak bila barangnya sudah terpakai (BR-06)

        $payable?->delete();
        $doc->lines()->delete();
    }

    private function postJournal(Purchase $doc): void
    {
        if (bccomp($doc->total, '0', 2) <= 0) {
            return;
        }

        $credit = $doc->payment_method === 'credit'
            ? AccountSetting::idFor('payable')
            : PaymentMethods::accountId($doc->payment_method, $doc->bank_id);

        $this->journal->handle($doc->date, [
            ['account_id' => AccountSetting::idFor('inventory'), 'debit' => $doc->total],
            ['account_id' => $credit, 'credit' => $doc->total],
        ], 'purchase', $doc->id, 'Pembelian '.$doc->number);
    }
}