<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Inventory\Models\StockLayer;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\StockDocumentLines;
use App\Domain\Inventory\StockLedger;
use App\Domain\Master\Models\Item;
use App\Domain\Settings\Actions\NextDocumentNumber;
use Illuminate\Support\Facades\DB;

final class SaveStockOpname
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ReceiveStock $receive,
        private ConsumeStockFifo $consume,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?StockOpname $doc = null): StockOpname
    {
        return DB::transaction(function () use ($data, $doc) {
            $deptId = (int) $data['department_id'];
            $lines = StockDocumentLines::resolve($data['lines'], allowZero: true); // fisik 0 diizinkan

            if ($doc) {
                $this->unpost->handle('stock_opname', $doc->id);
                $doc->lines()->delete();
            }

            $doc ??= new StockOpname();
            $doc->fill(['date' => $data['date'], 'department_id' => $deptId, 'memo' => $data['memo'] ?? null]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('stock_opname', $deptId, $data['date']);
            }

            $doc->save();

            $surplus = '0.00';
            $deficit = '0.00';

            foreach ($lines as $l) {
                $system = StockLedger::lockBalance($l['item_id'], $deptId)->qty_base; // stok sistem saat diposting
                $diff = bcsub($l['qty_base'], $system, 4);
                $sign = bccomp($diff, '0', 4);
                $cost = '0';
                $value = '0.00';

                if ($sign > 0) {
                    $movement = $this->receive->handle(
                        $l['item_id'], $deptId, $doc->date, $diff, $this->surplusCost($l['item'], $deptId), 'stock_opname', $doc->id,
                    );
                    $cost = $movement->unit_cost;
                    $value = $movement->value;
                    $surplus = bcadd($surplus, $value, 2);
                } elseif ($sign < 0) {
                    $movement = $this->consume->handle(
                        $l['item_id'], $deptId, $doc->date, ltrim($diff, '-'), 'stock_opname', $doc->id,
                    );
                    $cost = $movement->unit_cost;
                    $value = $movement->value;
                    $deficit = bcadd($deficit, $value, 2);
                }

                $doc->lines()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'qty_input' => $l['qty'],
                    'system_qty' => $system,
                    'physical_qty' => $l['qty_base'],
                    'diff' => $diff,
                    'unit_cost' => $cost,
                    'value' => $value,
                ]);
            }

            $this->postJournal($doc, $surplus, $deficit);

            return $doc;
        });
    }

    /** Barang lebih: biaya lapisan terbaru; bila belum ada lapisan, harga pokok master. [VERIFIKASI] */
    private function surplusCost(Item $item, int $deptId): string
    {
        $cost = StockLayer::query()
            ->where('item_id', $item->id)->where('department_id', $deptId)
            ->orderByDesc('received_at')->orderByDesc('id')->value('unit_cost');

        return (string) ($cost ?? $item->cost_price);
    }

    private function postJournal(StockOpname $doc, string $surplus, string $deficit): void
    {
        $lines = [];
        $inventory = null;
        $difference = null;

        if (bccomp($surplus, '0', 2) > 0 || bccomp($deficit, '0', 2) > 0) {
            $inventory = AccountSetting::idFor('inventory');
            $difference = AccountSetting::idFor('stock_adjustment');
        }

        if (bccomp($surplus, '0', 2) > 0) {
            $lines[] = ['account_id' => $inventory, 'debit' => $surplus];
            $lines[] = ['account_id' => $difference, 'credit' => $surplus];
        }

        if (bccomp($deficit, '0', 2) > 0) {
            $lines[] = ['account_id' => $difference, 'debit' => $deficit];
            $lines[] = ['account_id' => $inventory, 'credit' => $deficit];
        }

        if ($lines !== []) {
            $this->journal->handle($doc->date, $lines, 'stock_opname', $doc->id, 'Stok opname '.$doc->number);
        }
    }
}