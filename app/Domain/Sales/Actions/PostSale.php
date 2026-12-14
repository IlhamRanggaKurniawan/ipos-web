<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Actions\ConsumeStockFifo;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\StockLedger;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\ItemAssemblyComponent;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleReturn;
use App\Domain\Sales\SaleCalculator;
use App\Domain\Sales\SaleLines;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Domain\Settings\GeneralSettings;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

final class PostSale
{
    public function __construct(
        private NextDocumentNumber $numbers,
        private UnpostSource $unpost,
        private ConsumeStockFifo $consume,
        private PostJournal $journal,
    ) {}

    public function handle(array $data, ?Sale $doc = null, string $source = 'back_office'): Sale
    {
        return DB::transaction(function () use ($data, $doc, $source) {
            $deptId = (int) $data['department_id'];
            $customer = Customer::query()->lockForUpdate()->findOrFail((int) $data['customer_id']); // serialkan penjualan kredit per pelanggan

            if (! $customer->is_active) {
                StockLedger::fail('Pelanggan berstatus nonaktif.', 'customer_id');
            }

            if (! Department::query()->whereKey($deptId)->exists()) {
                StockLedger::fail('Departemen tidak ditemukan pada perusahaan ini.', 'department_id');
            }

            $digits = GeneralSettings::decimalDigits();
            $scale = min($digits, 2);
            $level = (int) (CustomerGroup::query()->whereKey($customer->group_id)->value('level') ?? 1); // BR-02

            $lines = SaleLines::resolve($data['lines'], $level);
            $calc = SaleCalculator::compute($lines, (string) ($data['discount'] ?? '0'), $digits);
            $payments = $this->payments($data['payments'] ?? [], $calc['total'], $scale);
            $credit = $this->sumOf($payments, 'credit', $scale);

            if ($doc) {
                $this->release($doc);
            }

            if (bccomp($credit, '0', 2) > 0) {
                $this->assertCredit($customer, $credit);
            }

            $doc ??= new Sale;
            $doc->fill([
                'date' => $data['date'],
                'source' => $source,
                'customer_id' => $customer->id,
                'department_id' => $deptId,
                'gross_total' => $calc['gross_total'],
                'subtotal' => $calc['subtotal'],
                'discount' => $calc['discount'],
                'total' => $calc['total'],
                'cogs_total' => '0',
                'memo' => $data['memo'] ?? null,
            ]);

            // BR-08: jatuh tempo = tanggal + N hari (pengaturan 0-100)
            $days = isset($data['due_days']) && $data['due_days'] !== '' ? (int) $data['due_days'] : GeneralSettings::defaultDueDays();
            $doc->due_date = bccomp($credit, '0', 2) > 0 ? $doc->date->copy()->addDays($days)->toDateString() : null;

            if (! $doc->exists) {
                $docType = $source === 'pos' ? 'pos_sale' : 'sale';
                $doc->number = $this->numbers->handle($docType, $deptId, $data['date']);
            }

            $doc->save();

            $created = [];

            foreach ($lines as $i => $l) {
                $in = $l['input'];

                $created[$i] = $doc->lines()->create([
                    'item_id' => $l['item_id'],
                    'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'],
                    'qty_base' => $l['qty_base'],
                    'price' => $in['price'],
                    'disc1' => $in['disc1'],
                    'disc2' => $in['disc2'],
                    'disc3' => $in['disc3'],
                    'line_discount' => $in['line_discount'],
                    'gross' => $calc['rows'][$i]['gross'],
                    'net' => $calc['rows'][$i]['net'],
                    'total' => $calc['rows'][$i]['total'],
                ]);
            }

            $cogsTotal = $this->moveStock($lines, $created, $doc, $deptId);

            foreach ($payments as $p) {
                $doc->payments()->create($p);
            }

            if (bccomp($credit, '0', 2) > 0) {
                Receivable::create([
                    'sale_id' => $doc->id,
                    'customer_id' => $customer->id,
                    'due_date' => $doc->due_date,
                    'amount' => $credit,
                ]);
            }

            $this->postJournals($doc, $payments, $cogsTotal);

            return $doc;
        });
    }

    public function cancel(Sale $doc): void
    {
        DB::transaction(function () use ($doc) {
            $this->release($doc);
            $doc->delete();
        });
    }

    /** Mengembalikan stok, membalik jurnal, dan menghapus piutang. Ditolak bila piutang sudah dibayar/diretur. */
    private function release(Sale $doc): void
    {
        $receivable = Receivable::query()->where('sale_id', $doc->id)->lockForUpdate()->first();

        if ($receivable && (bccomp($receivable->paid, '0', 2) > 0 || bccomp($receivable->returned, '0', 2) > 0)) {
            StockLedger::fail('Piutang penjualan ini sudah dibayar atau dipotong retur; batalkan pembayaran/retur tersebut terlebih dahulu.', 'sale');
        }

        if (SaleReturn::query()->where('sale_id', $doc->id)->exists()) {
            StockLedger::fail('Penjualan ini sudah memiliki retur jual; batalkan retur terlebih dahulu.', 'sale');
        }

        $this->unpost->handle('sale', $doc->id);

        $receivable?->delete();
        $doc->lines()->delete();
        $doc->payments()->delete();
    }

    /**
     * Stok keluar FIFO: barang langsung, atau komponen untuk rakitan (BR-04). Jasa dan non-inventory tanpa stok.
     * Permintaan diurutkan per item agar kunci baris tidak saling silang (BR-06).
     */
    private function moveStock(array $lines, array $created, Sale $doc, int $deptId): string
    {
        $demands = [];

        foreach ($lines as $i => $l) {
            $item = $l['item'];

            if ($item->type === 'goods') {
                $demands[] = ['item_id' => $item->id, 'qty_base' => $l['qty_base'], 'line' => $i];
            } elseif ($item->type === 'assembly') {
                foreach (ItemAssemblyComponent::query()->where('assembly_item_id', $item->id)->get() as $c) {
                    $conversion = ItemUnit::query()->where('item_id', $c->component_item_id)->where('unit_id', $c->unit_id)->value('conversion');

                    $demands[] = [
                        'item_id' => $c->component_item_id,
                        'qty_base' => Decimal::mul(Decimal::mul($l['qty_base'], $c->qty, 4), $conversion, 4),
                        'line' => $i,
                    ];
                }
            }
        }

        usort($demands, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);

        $cogsByLine = array_fill_keys(array_keys($lines), '0.00');
        $total = '0.00';

        foreach ($demands as $d) {
            $movement = $this->consume->handle(
                $d['item_id'], $deptId, $doc->date, $d['qty_base'], 'sale', $doc->id, $created[$d['line']]->id,
            );

            $cogsByLine[$d['line']] = bcadd($cogsByLine[$d['line']], $movement->value, 2);
            $total = bcadd($total, $movement->value, 2);
        }

        foreach ($created as $i => $line) {
            $line->cogs = $cogsByLine[$i];
            $line->save();
        }

        $doc->cogs_total = $total;
        $doc->save();

        return $total;
    }

    /** @return array<int, array{method:string, bank_id:?int, amount:string}> */
    private function payments(array $input, string $total, int $scale): array
    {
        $out = [];
        $sum = '0';

        foreach ($input as $p) {
            $amount = Decimal::round((string) ($p['amount'] ?? 0), $scale);

            if (bccomp($amount, '0', $scale) <= 0) {
                continue;
            }

            $method = (string) ($p['method'] ?? '');

            if (! in_array($method, PaymentMethods::keys(), true)) {
                StockLedger::fail('Metode pembayaran tidak dikenal.', 'payments');
            }

            if (PaymentMethods::needsBank($method) && empty($p['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk kartu debit/kredit.', 'payments');
            }

            $out[] = [
                'method' => $method,
                'bank_id' => PaymentMethods::needsBank($method) ? (int) $p['bank_id'] : null,
                'amount' => $amount,
            ];
            $sum = bcadd($sum, $amount, $scale);
        }

        if (bccomp($sum, $total, $scale) !== 0) {
            StockLedger::fail("Total pembayaran ({$sum}) harus sama dengan total penjualan ({$total}).", 'payments');
        }

        return $out;
    }

    private function sumOf(array $payments, string $method, int $scale): string
    {
        $sum = '0';

        foreach ($payments as $p) {
            if ($p['method'] === $method) {
                $sum = bcadd($sum, $p['amount'], $scale);
            }
        }

        return $sum;
    }

    /** Penjualan kredit: pelanggan terdaftar dan tidak melewati batas kredit (0 = tanpa batas) [VERIFIKASI]. */
    private function assertCredit(Customer $customer, string $credit): void
    {
        if ($customer->id === GeneralSettings::defaultCustomerId()) {
            StockLedger::fail('Penjualan kredit membutuhkan pelanggan terdaftar, bukan pelanggan umum.', 'payments');
        }

        if (bccomp($customer->credit_limit, '0', 2) <= 0) {
            return;
        }

        $owed = Receivable::query()->where('customer_id', $customer->id)
            ->selectRaw('COALESCE(SUM(amount - paid - returned), 0) AS owed')->first()->owed;

        if (bccomp(bcadd((string) $owed, $credit, 2), $customer->credit_limit, 2) > 0) {
            StockLedger::fail("Penjualan kredit melebihi batas kredit pelanggan ({$customer->credit_limit}); piutang berjalan {$owed}.", 'payments');
        }
    }

    private function postJournals(Sale $doc, array $payments, string $cogsTotal): void
    {
        if (bccomp($doc->gross_total, '0', 2) > 0) {
            $lines = [];

            foreach ($payments as $p) {
                $account = $p['method'] === 'credit'
                    ? AccountSetting::idFor('receivable')
                    : PaymentMethods::accountId($p['method'], $p['bank_id']);

                $lines[] = ['account_id' => $account, 'debit' => $p['amount']];
            }

            $discountTotal = bcsub($doc->gross_total, $doc->total, 2);

            if (bccomp($discountTotal, '0', 2) > 0) {
                $lines[] = ['account_id' => AccountSetting::idFor('sales_discount'), 'debit' => $discountTotal];
            }

            $lines[] = ['account_id' => AccountSetting::idFor('sales'), 'credit' => $doc->gross_total];

            $this->journal->handle($doc->date, $lines, 'sale', $doc->id, 'Penjualan '.$doc->number);
        }

        if (bccomp($cogsTotal, '0', 2) > 0) {
            $this->journal->handle($doc->date, [
                ['account_id' => AccountSetting::idFor('cogs'), 'debit' => $cogsTotal],
                ['account_id' => AccountSetting::idFor('inventory'), 'credit' => $cogsTotal],
            ], 'sale', $doc->id, 'HPP '.$doc->number);
        }
    }
}
