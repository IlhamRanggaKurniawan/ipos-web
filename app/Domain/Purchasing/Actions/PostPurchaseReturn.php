<?php

namespace App\Domain\Purchasing\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Inventory\Actions\ConsumeStockFifo;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\StockDocumentLines;
use App\Domain\Inventory\StockLedger;
use App\Domain\Purchasing\Models\Payable;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\PurchaseLine;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Domain\Settings\Actions\NextDocumentNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PostPurchaseReturn
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ConsumeStockFifo $consume,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?PurchaseReturn $doc = null): PurchaseReturn
    {
        return DB::transaction(function () use ($data, $doc) {
            $deptId = (int) $data['department_id'];
            $method = $data['refund_method'];
            $purchase = ! empty($data['purchase_id']) ? Purchase::query()->findOrFail((int) $data['purchase_id']) : null;

            if ($purchase && (int) $purchase->supplier_id !== (int) $data['supplier_id']) {
                StockLedger::fail('Supplier retur harus sama dengan supplier pembelian asal.', 'supplier_id');
            }

            if ($method === 'bank' && empty($data['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk pengembalian via bank.', 'bank_id');
            }

            if ($method === 'payable' && (! $purchase || $purchase->payment_method !== 'credit')) {
                StockLedger::fail('Potong hutang hanya untuk retur atas pembelian kredit yang dipilih sebagai pembelian asal.', 'refund_method');
            }

            $lines = StockDocumentLines::resolve($data['lines'], unique: false);

            if ($doc) {
                $this->release($doc);
            }

            $this->assertReturnable($lines, $purchase);

            $doc ??= new PurchaseReturn();
            $doc->fill([
                'date' => $data['date'],
                'supplier_id' => (int) $data['supplier_id'],
                'department_id' => $deptId,
                'purchase_id' => $purchase?->id,
                'refund_method' => $method,
                'bank_id' => $method === 'bank' ? (int) $data['bank_id'] : null,
                'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('purchase_return', $deptId, $data['date']);
                $doc->total = '0';
            }

            $doc->save();

            $total = '0.00';

            foreach ($lines as $l) {
                $purchaseLineId = $l['input']['purchase_line_id'] ?? null;

                // BR-07: ambil dulu dari lapisan pembelian asal bila masih ada, sisanya FIFO.
                $preferLayer = $purchaseLineId
                    ? StockMovement::query()->activeFor('purchase', $purchase->id)
                        ->where('source_line_id', $purchaseLineId)->where('direction', 'in')->value('layer_id')
                    : null;

                $movement = $this->consume->handle(
                    $l['item_id'], $deptId, $doc->date, $l['qty_base'], 'purchase_return', $doc->id, null, $preferLayer,
                );

                if ($l['item']->track_serial) {
                    SerialLedger::returnOut($l['item_id'], $deptId, $l['input']['serials'] ?? [], $l['qty_base'], 'purchase_return', $doc->id, null);
                }

                $doc->lines()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'purchase_line_id' => $purchaseLineId,
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'unit_cost' => $movement->unit_cost,
                    'value' => $movement->value,
                ]);

                $total = bcadd($total, $movement->value, 2);
            }

            $doc->total = $total;
            $doc->save();

            if ($method === 'payable') {
                $this->creditPayable($purchase, $total);
            }

            $this->postJournal($doc);

            return $doc;
        });
    }

    public function cancel(PurchaseReturn $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->release($doc);
            $doc->delete();
        });
    }

    /** Jumlah (satuan dasar) yang sudah diretur per baris pembelian, tanpa retur yang dibatalkan. */
    public static function returnedBase(array $purchaseLineIds): Collection
    {
        return PurchaseReturnLine::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_lines.return_id')
            ->whereNull('purchase_returns.deleted_at')
            ->whereIn('purchase_return_lines.purchase_line_id', $purchaseLineIds)
            ->groupBy('purchase_return_lines.purchase_line_id')
            ->selectRaw('purchase_return_lines.purchase_line_id AS line_id, SUM(purchase_return_lines.qty_base) AS qty')
            ->pluck('qty', 'line_id');
    }

    private function release(PurchaseReturn $doc): void
    {
        if ($doc->refund_method === 'payable' && $doc->purchase_id) {
            $payable = Payable::query()->where('purchase_id', $doc->purchase_id)->lockForUpdate()->first();

            if ($payable) {
                $payable->returned = bcsub($payable->returned, $doc->total, 2);
                $payable->save();
            }
        }

        $this->unpost->handle('purchase_return', $doc->id);
        $doc->lines()->delete();
    }

    /** Jumlah retur per baris pembelian tidak boleh melebihi yang dibeli dikurangi retur sebelumnya. */
    private function assertReturnable(array $lines, ?Purchase $purchase): void
    {
        $ids = [];

        foreach ($lines as $l) {
            if ($purchase && empty($l['input']['purchase_line_id'])) {
                StockLedger::fail('Retur atas pembelian asal: setiap baris harus mengacu ke baris pembelian.', 'lines');
            }

            if (! empty($l['input']['purchase_line_id'])) {
                $ids[] = (int) $l['input']['purchase_line_id'];
            }
        }

        if ($ids === []) {
            return;
        }

        if (! $purchase) {
            StockLedger::fail('Baris yang mengacu ke pembelian membutuhkan pembelian asal.', 'purchase_id');
        }

        $purchased = PurchaseLine::query()->whereIn('id', $ids)->get()->keyBy('id');
        $left = self::returnedBase($ids)->map(fn ($returned, $id) => bcsub($purchased[$id]->qty_base ?? '0', $returned, 4));

        foreach ($lines as $l) {
            $id = (int) ($l['input']['purchase_line_id'] ?? 0);

            if ($id === 0) {
                continue;
            }

            $line = $purchased->get($id);

            if (! $line || (int) $line->purchase_id !== $purchase->id || (int) $line->item_id !== $l['item_id']) {
                StockLedger::fail('Baris retur tidak sesuai dengan baris pembelian asal.', 'lines');
            }

            $available = $left->get($id, $line->qty_base);

            if (bccomp($l['qty_base'], $available, 4) > 0) {
                StockLedger::fail("Jumlah retur item {$l['item']->code} melebihi sisa yang dapat diretur (tersisa {$available} satuan dasar).", 'lines');
            }

            $left->put($id, bcsub($available, $l['qty_base'], 4));
        }
    }

    private function creditPayable(Purchase $purchase, string $total): void
    {
        $payable = Payable::query()->where('purchase_id', $purchase->id)->lockForUpdate()->first();

        if (! $payable) {
            StockLedger::fail('Hutang pembelian asal tidak ditemukan.', 'refund_method');
        }

        $outstanding = $payable->outstanding();

        if (bccomp($total, $outstanding, 2) > 0) {
            StockLedger::fail("Nilai retur ({$total}) melebihi sisa hutang ({$outstanding}); pilih pengembalian kas atau bank.", 'refund_method');
        }

        $payable->returned = bcadd($payable->returned, $total, 2);
        $payable->save();
    }

    private function postJournal(PurchaseReturn $doc): void
    {
        if (bccomp($doc->total, '0', 2) <= 0) {
            return;
        }

        $debit = match ($doc->refund_method) {
            'payable' => AccountSetting::idFor('payable'),
            'bank' => PaymentMethods::accountId('debit', $doc->bank_id),
            default => PaymentMethods::accountId('cash', null),
        };

        $this->journal->handle($doc->date, [
            ['account_id' => $debit, 'debit' => $doc->total],
            ['account_id' => AccountSetting::idFor('inventory'), 'credit' => $doc->total],
        ], 'purchase_return', $doc->id, 'Retur beli '.$doc->number);
    }
}