<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\StockLayer;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\StockDocumentLines;
use App\Domain\Inventory\StockLedger;
use App\Domain\Settings\Actions\NextDocumentNumber;
use Illuminate\Support\Facades\DB;

final class SaveStockTransfer
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ReceiveStock $receive,
        private ConsumeStockFifo $consume,
    ) {}

    public function handle(array $data, ?StockTransfer $doc = null): StockTransfer
    {
        return DB::transaction(function () use ($data, $doc) {
            $from = (int) $data['from_department_id'];
            $to = (int) $data['to_department_id'];

            if ($from === $to) {
                StockLedger::fail('Gudang asal dan tujuan tidak boleh sama.', 'to_department_id');
            }

            $lines = StockDocumentLines::resolve($data['lines']);

            if ($doc) {
                $this->unpost->handle('stock_transfer', $doc->id); // ditolak bila stok di gudang tujuan sudah terpakai
                $doc->lines()->delete();
            }

            $doc ??= new StockTransfer();
            $doc->fill([
                'date' => $data['date'], 'from_department_id' => $from, 'to_department_id' => $to, 'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('stock_transfer', $from, $data['date']);
            }

            $doc->save();

            foreach ($lines as $l) {
                // Kunci kedua saldo dengan urutan gudang yang sama di semua transaksi (anti-deadlock).
                foreach (collect([$from, $to])->sort()->all() as $deptId) {
                    StockLedger::lockBalance($l['item_id'], $deptId);
                }

                $out = $this->consume->handle($l['item_id'], $from, $doc->date, $l['qty_base'], 'stock_transfer', $doc->id);

                foreach ($out->consumptions()->orderBy('id')->get() as $c) {
                    $receivedAt = StockLayer::query()->whereKey($c->layer_id)->value('received_at');

                    $this->receive->handle(
                        $l['item_id'], $to, $doc->date, $c->qty_base, $c->unit_cost, 'stock_transfer', $doc->id, null, $receivedAt,
                    );
                }

                $doc->lines()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'value' => $out->value,
                ]);
            }

            return $doc;
        });
    }
}