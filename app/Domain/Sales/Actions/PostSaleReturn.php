<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Actions\ReceiveStock;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Inventory\StockLedger;
use App\Domain\Master\Models\Department;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Sales\Models\CustomerPoint;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleLine;
use App\Domain\Sales\Models\SaleReturn;
use App\Domain\Sales\Models\SaleReturnLine;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Domain\Settings\GeneralSettings;
use App\Support\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PostSaleReturn
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ReceiveStock $receive,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?SaleReturn $doc = null): SaleReturn
    {
        return DB::transaction(function () use ($data, $doc) {
            $sale = Sale::query()->lockForUpdate()->findOrFail((int) $data['sale_id']); // serialkan retur pada penjualan yang sama
            $deptId = (int) $data['department_id'];
            $method = $data['refund_method'];
            $scale = min(GeneralSettings::decimalDigits(), 2);

            if ((int) $sale->customer_id !== (int) $data['customer_id']) {
                StockLedger::fail('Pelanggan retur harus sama dengan pelanggan penjualan asal.', 'customer_id');
            }

            if (! Department::query()->whereKey($deptId)->exists()) {
                StockLedger::fail('Departemen tidak ditemukan pada perusahaan ini.', 'department_id');
            }

            if ($method === 'bank' && empty($data['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk pengembalian via bank.', 'bank_id');
            }

            if ($method === 'receivable' && ! Receivable::query()->where('sale_id', $sale->id)->exists()) {
                StockLedger::fail('Potong piutang hanya untuk retur atas penjualan kredit.', 'refund_method');
            }

            $ids = array_map(fn ($l) => (int) $l['sale_line_id'], $data['lines']);

            if (count($ids) !== count(array_unique($ids))) {
                StockLedger::fail('Baris penjualan yang sama tidak boleh muncul dua kali.', 'lines');
            }

            $saleLines = SaleLine::query()->whereIn('id', $ids)->where('sale_id', $sale->id)->get()->keyBy('id');

            if ($saleLines->count() !== count($ids)) {
                StockLedger::fail('Baris retur harus berasal dari penjualan asal.', 'lines');
            }

            if ($doc) {
                $this->release($doc);
            }

            [$returnedQty, $returnedAmount] = self::returned($ids);
            $plan = [];

            foreach ($data['lines'] as $l) {
                $sl = $saleLines[(int) $l['sale_line_id']];
                $qty = Decimal::round((string) $l['qty'], 4);

                if (bccomp($qty, '0', 4) <= 0) {
                    StockLedger::fail('Jumlah retur harus lebih dari 0.', 'lines');
                }

                $qtyBase = Decimal::round(bcmul($qty, bcdiv($sl->qty_base, $sl->qty, 10), 10), 4);
                $leftBase = bcsub($sl->qty_base, (string) $returnedQty->get($sl->id, '0'), 4);

                if (bccomp($qtyBase, $leftBase, 4) > 0) {
                    StockLedger::fail('Jumlah retur melebihi sisa yang dapat diretur pada baris penjualan (sisa '.Decimal::trim($leftBase).' satuan dasar).', 'lines');
                }

                // Retur terakhir pada sebuah baris mengambil sisa nilai persis; selain itu prorata nilai bersih baris.
                $leftAmount = bcsub($sl->total, (string) $returnedAmount->get($sl->id, '0'), 2);
                $amount = bccomp($qtyBase, $leftBase, 4) === 0
                    ? $leftAmount
                    : Decimal::round(bcdiv(bcmul($sl->total, $qtyBase, 10), $sl->qty_base, 10), $scale);

                if (bccomp($amount, $leftAmount, 2) > 0) {
                    $amount = $leftAmount;
                }

                $plan[] = ['sl' => $sl, 'qty' => $qty, 'qty_base' => $qtyBase, 'amount' => $amount, 'serials' => $l['serials'] ?? []];
            }

            $doc ??= new SaleReturn();
            $doc->fill([
                'date' => $data['date'],
                'customer_id' => $sale->customer_id,
                'department_id' => $deptId,
                'sale_id' => $sale->id,
                'refund_method' => $method,
                'bank_id' => $method === 'bank' ? (int) $data['bank_id'] : null,
                'memo' => $data['memo'] ?? null,
            ]);

            if (! $doc->exists) {
                $doc->number = $this->numbers->handle('sale_return', $deptId, $data['date']);
                $doc->total = '0';
                $doc->cogs_total = '0';
            }

            $doc->save();

            $created = [];
            $total = '0.00';

            foreach ($plan as $i => $p) {
                $created[$i] = $doc->lines()->create([
                    'sale_line_id' => $p['sl']->id,
                    'item_id' => $p['sl']->item_id,
                    'unit_id' => $p['sl']->unit_id,
                    'qty' => $p['qty'],
                    'qty_base' => $p['qty_base'],
                    'amount' => $p['amount'],
                ]);

                $total = bcadd($total, $p['amount'], 2);
            }

            $cogsTotal = $this->restoreStock($plan, $created, $doc, $sale, $deptId);

            $doc->total = $total;
            $doc->cogs_total = $cogsTotal;
            $doc->save();

            if ($method === 'receivable') {
                $this->creditReceivable($sale, $total);
            }

            $this->reversePoints($doc, $sale);
            $this->postJournals($doc, $total, $cogsTotal);

            return $doc;
        });
    }

    public function cancel(SaleReturn $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->release($doc);
            $doc->delete();
        });
    }

    /**
     * Jumlah (satuan dasar) dan nilai yang sudah diretur per baris penjualan, tanpa retur yang dibatalkan.
     *
     * @return array{0: Collection, 1: Collection}
     */
    public static function returned(array $saleLineIds, ?int $exceptReturnId = null): array
    {
        $rows = SaleReturnLine::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_lines.return_id')
            ->whereNull('sale_returns.deleted_at')
            ->when($exceptReturnId, fn ($q) => $q->where('sale_return_lines.return_id', '<>', $exceptReturnId))
            ->whereIn('sale_return_lines.sale_line_id', $saleLineIds)
            ->groupBy('sale_return_lines.sale_line_id')
            ->selectRaw('sale_return_lines.sale_line_id AS line_id, SUM(sale_return_lines.qty_base) AS qty, SUM(sale_return_lines.amount) AS amount')
            ->get();

        return [$rows->pluck('qty', 'line_id'), $rows->pluck('amount', 'line_id')];
    }

    /**
     * BR-07: lapisan stok baru dengan HPP dari pergerakan penjualan asal. Rakitan mengembalikan komponennya.
     * Permintaan diurutkan per item agar kunci baris tidak saling silang (BR-06).
     */
    private function restoreStock(array $plan, array $created, SaleReturn $doc, Sale $sale, int $deptId): string
    {
        $demands = [];

        foreach ($plan as $i => $p) {
            $movements = StockMovement::query()->activeFor('sale', $sale->id)
                ->where('source_line_id', $p['sl']->id)->where('direction', 'out')->get();

            foreach ($movements as $m) {
                $qty = Decimal::round(bcdiv(bcmul($m->qty_base, $p['qty_base'], 10), $p['sl']->qty_base, 10), 4);

                if (bccomp($qty, '0', 4) > 0) {
                    $demands[] = ['item_id' => $m->item_id, 'qty' => $qty, 'cost' => $m->unit_cost, 'line' => $i];
                }
            }
        }

        usort($demands, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);

        $cogsByLine = array_fill_keys(array_keys($plan), '0.00');
        $total = '0.00';

        foreach ($demands as $d) {
            $movement = $this->receive->handle(
                $d['item_id'], $deptId, $doc->date, $d['qty'], $d['cost'], 'sale_return', $doc->id, $created[$d['line']]->id,
            );

            $cogsByLine[$d['line']] = bcadd($cogsByLine[$d['line']], $movement->value, 2);
            $total = bcadd($total, $movement->value, 2);
        }

        foreach ($plan as $i => $p) {
            if (SerialLedger::tracks((int) $p['sl']->item_id)) {
                SerialLedger::returnIn((int) $p['sl']->item_id, $deptId, $p['serials'], $p['qty_base'], 'sale_return', $doc->id, $created[$i]->id, $sale->id, $p['sl']->id);
            }
        }

        foreach ($created as $i => $line) {
            $line->cogs = $cogsByLine[$i];
            $line->save();
        }

        return $total;
    }

    private function release(SaleReturn $doc): void
    {
        if ($doc->refund_method === 'receivable') {
            $receivable = Receivable::query()->where('sale_id', $doc->sale_id)->lockForUpdate()->first();

            if ($receivable) {
                $receivable->returned = bcsub($receivable->returned, $doc->total, 2);
                $receivable->save();
            }
        }

        CustomerPoint::query()->where('sale_return_id', $doc->id)->delete();
        $this->unpost->handle('sale_return', $doc->id); // ditolak bila barang retur sudah terjual lagi (BR-06)
        $doc->lines()->delete();
    }

    /**
     * BR-10: poin yang diperoleh dari penjualan dibalik sebanding nilai yang diretur (kumulatif, dibulatkan ke bawah);
     * dibatasi sisa saldo pelanggan agar saldo tidak negatif. Poin yang ditukar tidak dikembalikan [VERIFIKASI].
     */
    private function reversePoints(SaleReturn $doc, Sale $sale): void
    {
        $earned = (int) CustomerPoint::query()->where('sale_id', $sale->id)->where('type', 'earn')->sum('points');

        if ($earned <= 0 || bccomp($sale->total, '0', 2) <= 0) {
            return;
        }

        $reversed = abs((int) CustomerPoint::query()->where('sale_id', $sale->id)->whereNotNull('sale_return_id')->where('sale_return_id', '<>', $doc->id)->sum('points'));
        $returnedAmount = (string) (SaleReturn::query()->where('sale_id', $sale->id)->sum('total') ?: '0'); // termasuk retur ini (sudah tersimpan)
        $target = (int) bcdiv(bcmul((string) $earned, $returnedAmount, 4), $sale->total, 0);
        $delta = min($target - $reversed, CustomerPoint::balance($sale->customer_id));

        if ($delta > 0) {
            CustomerPoint::create([
                'customer_id' => $sale->customer_id, 'sale_id' => $sale->id, 'sale_return_id' => $doc->id, 'date' => $doc->date,
                'type' => 'adjust', 'points' => -$delta, 'memo' => 'Retur '.$doc->number,
            ]);
        }
    }

    private function creditReceivable(Sale $sale, string $total): void
    {
        $receivable = Receivable::query()->where('sale_id', $sale->id)->lockForUpdate()->first();

        if (! $receivable) {
            StockLedger::fail('Piutang penjualan asal tidak ditemukan.', 'refund_method');
        }

        $outstanding = $receivable->outstanding();

        if (bccomp($total, $outstanding, 2) > 0) {
            StockLedger::fail("Nilai retur ({$total}) melebihi sisa piutang ({$outstanding}); pilih pengembalian kas atau bank.", 'refund_method');
        }

        $receivable->returned = bcadd($receivable->returned, $total, 2);
        $receivable->save();
    }

    private function postJournals(SaleReturn $doc, string $total, string $cogsTotal): void
    {
        if (bccomp($total, '0', 2) > 0) {
            $credit = match ($doc->refund_method) {
                'receivable' => AccountSetting::idFor('receivable'),
                'bank' => PaymentMethods::accountId('debit', $doc->bank_id),
                default => PaymentMethods::accountId('cash', null),
            };

            $this->journal->handle($doc->date, [
                ['account_id' => AccountSetting::idFor('sales_return'), 'debit' => $total],
                ['account_id' => $credit, 'credit' => $total],
            ], 'sale_return', $doc->id, 'Retur jual '.$doc->number);
        }

        if (bccomp($cogsTotal, '0', 2) > 0) {
            $this->journal->handle($doc->date, [
                ['account_id' => AccountSetting::idFor('inventory'), 'debit' => $cogsTotal],
                ['account_id' => AccountSetting::idFor('cogs'), 'credit' => $cogsTotal],
            ], 'sale_return', $doc->id, 'HPP retur '.$doc->number);
        }
    }
}