<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\StockDocumentLines;
use App\Domain\Inventory\StockLedger;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

final class SaveStockAdjustment
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ReceiveStock $receive,
        private ConsumeStockFifo $consume,
        private PostJournal $journal,
    ) {}

    public function handle(string $type, array $data, ?StockAdjustment $doc = null): StockAdjustment
    {
        return DB::transaction(function () use ($type, $data, $doc) {
            if ($doc && $doc->type !== $type) {
                StockLedger::fail('Jenis dokumen tidak sesuai.', 'type');
            }

            $deptId = (int) $data['department_id'];
            $lines = StockDocumentLines::resolve($data['lines']);

            if ($doc) {
                $this->unpost->handle('stock_adjustment', $doc->id); // ditolak bila membuat stok negatif
                $doc->lines()->delete();
            }

            $doc ??= new StockAdjustment();
            $doc->fill(['date' => $data['date'], 'department_id' => $deptId, 'type' => $type, 'memo' => $data['memo'] ?? null]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle("stock_adjustment_{$type}", $deptId, $data['date']);
            }

            $doc->save();

            $total = '0.00';

            foreach ($lines as $l) {
                $movement = $type === 'in'
                    ? $this->receive->handle($l['item_id'], $deptId, $doc->date, $l['qty_base'], $this->baseCost($l), 'stock_adjustment', $doc->id)
                    : $this->consume->handle($l['item_id'], $deptId, $doc->date, $l['qty_base'], 'stock_adjustment', $doc->id);

                $doc->lines()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'unit_cost' => $movement->unit_cost,
                    'value' => $movement->value,
                ]);

                $total = bcadd($total, $movement->value, 2);
            }

            $this->postJournal($doc, $type, $total);

            return $doc;
        });
    }

    /** Harga masuk diisi per satuan yang dipilih; disimpan per satuan dasar. */
    private function baseCost(array $line): string
    {
        $cost = (string) ($line['unit_cost'] ?? '0');

        if (bccomp($cost, '0', 4) < 0) {
            StockLedger::fail('Harga tidak boleh negatif.', 'lines');
        }

        return Decimal::round(bcdiv($cost, $line['conversion'], 8), 4);
    }

    private function postJournal(StockAdjustment $doc, string $type, string $total): void
    {
        if (bccomp($total, '0', 2) <= 0) {
            return;
        }

        $inventory = AccountSetting::idFor('inventory');
        $difference = AccountSetting::idFor('stock_adjustment');

        $lines = $type === 'in'
            ? [['account_id' => $inventory, 'debit' => $total], ['account_id' => $difference, 'credit' => $total]]
            : [['account_id' => $difference, 'debit' => $total], ['account_id' => $inventory, 'credit' => $total]];

        $this->journal->handle($doc->date, $lines, 'stock_adjustment', $doc->id, ($type === 'in' ? 'Item masuk ' : 'Item keluar ').$doc->number);
    }
}