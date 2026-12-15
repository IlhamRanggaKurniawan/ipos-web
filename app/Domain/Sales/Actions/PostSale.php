<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Actions\ConsumeStockFifo;
use App\Domain\Inventory\Actions\UnpostSource;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Inventory\StockLedger;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\ItemAssemblyComponent;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Master\Models\Salesperson;
use App\Domain\Orders\Actions\OrderFulfillment;
use App\Domain\Orders\Models\SaleOrder;
use App\Domain\Sales\Models\CustomerPoint;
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
            $group = CustomerGroup::query()->find($customer->group_id);
            $level = (int) ($group?->level ?? 1); // BR-02

            if ($doc) {
                $this->release($doc);
            }

            $salespeople = $this->salespeople($data['salespeople'] ?? []);
            $redeem = (int) ($data['redeem_points'] ?? 0);
            $pointDiscount = $this->pointDiscount($customer, $group, $redeem);

            $lines = SaleLines::resolve($data['lines'], $level);
            $invoiceDiscount = bcadd((string) ($data['discount'] ?? '0'), $pointDiscount, 2);
            $calc = SaleCalculator::compute($lines, $invoiceDiscount, $digits);
            $order = $this->order($data['order_id'] ?? null, $customer);
            $fulfil = $order ? OrderFulfillment::prepare('sale', $order, $lines, $calc['total']) : null;
            $deposit = $fulfil['deposit'] ?? '0';

            $payments = $this->payments($data['payments'] ?? [], bcsub($calc['total'], $deposit, $scale), $scale);
            $credit = $this->sumOf($payments, 'credit', $scale);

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
                'order_id' => $order?->id,
                'deposit_applied' => $deposit,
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

            foreach ($salespeople as $s) {
                $doc->salespeople()->create($s);
            }

            $this->recordPoints($doc, $customer, $group, $redeem);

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

            if ($order) {
                OrderFulfillment::apply('sale', $order, $fulfil, $created, $lines);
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

        OrderFulfillment::release('sale', $doc, $doc->lines()->get(['id', 'qty', 'order_line_id'])); // BR-09: pesanan kembali terbuka sebesar faktur ini
        $this->unpost->handle('sale', $doc->id);

        CustomerPoint::query()->where('sale_id', $doc->id)->delete();

        if (CustomerPoint::balance((int) $doc->customer_id) < 0) {
            StockLedger::fail('Poin dari penjualan ini sudah dipakai pada penjualan lain; batalkan penjualan tersebut terlebih dahulu.', 'sale');
        }

        $doc->salespeople()->delete();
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
                $demands[] = ['item_id' => $item->id, 'qty_base' => $l['qty_base'], 'line' => $i, 'serials' => $l['input']['serials'] ?? []];
            } elseif ($item->type === 'assembly') {
                foreach (ItemAssemblyComponent::query()->where('assembly_item_id', $item->id)->get() as $c) {
                    $conversion = ItemUnit::query()->where('item_id', $c->component_item_id)->where('unit_id', $c->unit_id)->value('conversion');

                    if (SerialLedger::tracks((int) $c->component_item_id)) {
                        StockLedger::fail("Rakitan {$item->code} memakai komponen ber-serial; belum didukung.", 'lines');
                    }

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

            if (array_key_exists('serials', $d) && SerialLedger::tracks($d['item_id'])) {
                SerialLedger::issue($d['item_id'], $deptId, $d['serials'], $d['qty_base'], 'sale', $doc->id, $created[$d['line']]->id);
            }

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

    /** BR-09: pesanan harus terbuka dan milik pelanggan yang sama; DP-nya dipakai mengurangi tagihan. */
    private function order(mixed $orderId, Customer $customer): ?SaleOrder
    {
        if (empty($orderId)) {
            return null;
        }

        $order = SaleOrder::query()->lockForUpdate()->find((int) $orderId);

        if (! $order) {
            StockLedger::fail('Pesanan jual tidak ditemukan.', 'order_id');
        }

        if (! in_array($order->status, ['open', 'partial'], true)) {
            StockLedger::fail("Pesanan {$order->number} sudah menjadi faktur.", 'order_id');
        }

        if ((int) $order->customer_id !== (int) $customer->id) {
            StockLedger::fail('Pelanggan faktur harus sama dengan pelanggan pesanan.', 'order_id');
        }

        return $order;
    }

    /** BR-15: sampai 4 sales berbeda, bagian komisi total 100%. Kosong berarti tanpa sales. */
    private function salespeople(array $input): array
    {
        $rows = array_values(array_filter($input, fn ($s) => ! empty($s['salesperson_id'])));

        if ($rows === []) {
            return [];
        }

        if (count($rows) > 4) {
            StockLedger::fail('Satu faktur maksimal 4 sales.', 'salespeople');
        }

        $ids = array_map(fn ($s) => (int) $s['salesperson_id'], $rows);

        if (count(array_unique($ids)) !== count($ids)) {
            StockLedger::fail('Sales yang sama tidak boleh dipilih dua kali.', 'salespeople');
        }

        if (Salesperson::query()->whereIn('id', $ids)->where('is_active', true)->count() !== count($ids)) {
            StockLedger::fail('Sales tidak ditemukan atau nonaktif.', 'salespeople');
        }

        $sum = '0';
        $out = [];

        foreach ($rows as $s) {
            $share = Decimal::round((string) ($s['share_pct'] ?? 0), 2);

            if (bccomp($share, '0', 2) <= 0) {
                StockLedger::fail('Bagian komisi sales harus lebih dari 0%.', 'salespeople');
            }

            $sum = bcadd($sum, $share, 2);
            $out[] = ['salesperson_id' => (int) $s['salesperson_id'], 'share_pct' => $share];
        }

        if (bccomp($sum, '100', 2) !== 0) {
            StockLedger::fail("Total bagian komisi sales harus 100% (sekarang {$sum}%).", 'salespeople');
        }

        return $out;
    }

    /** BR-10: poin ditukar menjadi potongan faktur sebesar poin x nilai poin grup [VERIFIKASI untuk mode tukar barang]. */
    private function pointDiscount(Customer $customer, ?CustomerGroup $group, int $redeem): string
    {
        if ($redeem <= 0) {
            return '0';
        }

        if (! $group || $group->point_mode === 'none' || bccomp($group->point_value, '0', 2) <= 0) {
            StockLedger::fail('Grup pelanggan ini tidak memakai point.', 'redeem_points');
        }

        if ($redeem > CustomerPoint::balance($customer->id)) {
            StockLedger::fail('Poin pelanggan tidak cukup.', 'redeem_points');
        }

        return bcmul((string) $redeem, $group->point_value, 2);
    }

    private function recordPoints(Sale $doc, Customer $customer, ?CustomerGroup $group, int $redeem): void
    {
        if ($redeem > 0) {
            CustomerPoint::create(['customer_id' => $customer->id, 'sale_id' => $doc->id, 'date' => $doc->date, 'type' => 'redeem', 'points' => -$redeem, 'memo' => 'Tukar poin '.$doc->number]);
        }

        if ($group && $group->point_mode !== 'none' && bccomp($group->point_per_amount, '0', 2) > 0) {
            $earned = (int) bcdiv($doc->total, $group->point_per_amount, 0);

            if ($earned > 0) {
                CustomerPoint::create(['customer_id' => $customer->id, 'sale_id' => $doc->id, 'date' => $doc->date, 'type' => 'earn', 'points' => $earned, 'memo' => 'Belanja '.$doc->number]);
            }
        }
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

            if (bccomp($doc->deposit_applied, '0', 2) > 0) {
                $lines[] = ['account_id' => AccountSetting::idFor('customer_deposit'), 'debit' => $doc->deposit_applied]; // BR-09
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
