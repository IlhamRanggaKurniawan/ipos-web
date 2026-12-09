<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Actions\ReverseJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\OpeningStock;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\StockLedger;
use Illuminate\Support\Facades\DB;

final class SaveOpeningStock
{
    public function __construct(
        private ReceiveStock $receive,
        private ReverseStockMovement $reverseStock,
        private PostJournal $postJournal,
        private ReverseJournal $reverseJournal,
    ) {}

    public function handle(array $data, ?OpeningStock $row = null): OpeningStock
    {
        return DB::transaction(function () use ($data, $row) {
            $this->assertUnique((int) $data['item_id'], (int) $data['department_id'], $row?->id);

            if ($row) {
                $this->unpost($row);
            }

            $row ??= new OpeningStock();
            $row->fill([
                'item_id' => (int) $data['item_id'],
                'department_id' => (int) $data['department_id'],
                'qty' => $data['qty'],
                'unit_cost' => $data['unit_cost'],
                'as_of' => $data['as_of'],
            ])->save();

            $this->post($row);

            return $row;
        });
    }

    public function unpost(OpeningStock $row): void
    {
        foreach (StockMovement::query()->activeFor('opening_stock', $row->id)->get() as $movement) {
            $this->reverseStock->handle($movement);
        }

        foreach (Journal::query()->activeFor('opening_stock', $row->id)->get() as $journal) {
            $this->reverseJournal->handle($journal);
        }
    }

    private function post(OpeningStock $row): void
    {
        $movement = $this->receive->handle(
            $row->item_id, $row->department_id, $row->as_of, (string) $row->qty, (string) $row->unit_cost,
            'opening_stock', $row->id,
        );

        if (bccomp($movement->value, '0', 2) > 0) {
            $this->postJournal->handle($row->as_of, [
                ['account_id' => AccountSetting::idFor('inventory'), 'debit' => $movement->value, 'memo' => 'Saldo awal stok'],
                ['account_id' => AccountSetting::idFor('opening_equity'), 'credit' => $movement->value, 'memo' => 'Saldo awal stok'],
            ], 'opening_stock', $row->id, 'Saldo awal stok');
        }
    }

    private function assertUnique(int $itemId, int $departmentId, ?int $ignoreId): void
    {
        $exists = OpeningStock::query()
            ->where('item_id', $itemId)->where('department_id', $departmentId)
            ->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))
            ->exists();

        if ($exists) {
            StockLedger::fail('Saldo awal untuk item dan departemen ini sudah ada; ubah baris yang ada.', 'item_id');
        }
    }
}