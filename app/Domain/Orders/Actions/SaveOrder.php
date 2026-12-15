<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Accounting\Actions\PostJournal;
use App\Domain\Accounting\Actions\ReverseJournal;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\StockDocumentLines;
use App\Domain\Inventory\StockLedger;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Supplier;
use App\Domain\Orders\Models\PurchaseOrder;
use App\Domain\Orders\Models\SaleOrder;
use App\Domain\Purchasing\PurchaseCalculator;
use App\Domain\Sales\SaleCalculator;
use App\Domain\Sales\SaleLines;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Domain\Settings\GeneralSettings;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pesanan jual (kind=sale) dan pesanan beli (kind=purchase) dengan DP (BR-09).
 * DP dijurnal saat dicatat: jual = Kas/Bank lawan Uang Muka Pelanggan; beli = Uang Muka Supplier lawan Kas/Bank.
 * Pesanan tidak menggerakkan stok. Setelah menjadi faktur, pesanan terkunci (status invoiced).
 */
final class SaveOrder
{
    public function __construct(private NextDocumentNumber $numbers, private PostJournal $journal, private ReverseJournal $reverse) {}

    public function handle(string $kind, array $data, ?Model $order = null): Model
    {
        return DB::transaction(function () use ($kind, $data, $order) {
            $cfg = self::config($kind);
            $partyId = (int) $data['party_id'];
            $deptId = (int) $data['department_id'];
            $digits = GeneralSettings::decimalDigits();

            if ($order) {
                $order = $cfg['model']::query()->lockForUpdate()->findOrFail($order->id);

                if ($order->status !== 'open') {
                    StockLedger::fail('Pesanan sudah (sebagian) difakturkan dan tidak dapat diubah.', 'order');
                }
            }

            if (! Department::query()->whereKey($deptId)->exists()) {
                StockLedger::fail('Departemen tidak ditemukan pada perusahaan ini.', 'department_id');
            }

            if ($kind === 'sale') {
                $party = Customer::query()->find($partyId);

                if (! $party || ! $party->is_active) {
                    StockLedger::fail('Pelanggan tidak ditemukan atau nonaktif.', 'party_id');
                }

                $level = (int) (CustomerGroup::query()->whereKey($party->group_id)->value('level') ?? 1);
                $lines = SaleLines::resolve($data['lines'], $level);
                $calc = SaleCalculator::compute($lines, (string) ($data['discount'] ?? '0'), $digits);
            } else {
                if (! Supplier::query()->whereKey($partyId)->exists()) {
                    StockLedger::fail('Supplier tidak ditemukan pada perusahaan ini.', 'party_id');
                }

                $lines = StockDocumentLines::resolve($data['lines'], unique: false);
                $calc = PurchaseCalculator::compute($lines, (string) ($data['discount'] ?? '0'), $digits);
                $calc['total'] = bcsub($calc['subtotal'], $calc['discount'], 2);
            }

            $deposits = $this->deposits($data['deposits'] ?? [], $calc['total'], $data['date']);

            if ($order) {
                $this->unpostDeposits($kind, $order);
                $order->lines()->delete();
                $order->deposits()->delete();
            }

            $order ??= new ($cfg['model'])();
            $order->fill([
                'date' => $data['date'], $cfg['fk'] => $partyId, 'department_id' => $deptId,
                'subtotal' => $calc['subtotal'], 'discount' => $calc['discount'], 'total' => $calc['total'], 'memo' => $data['memo'] ?? null,
            ]);

            if (! $order->exists) {
                $order->number = $this->numbers->handle("{$kind}_order", $deptId, $data['date']);
                $order->status = 'open';
            }

            $order->save();

            foreach ($lines as $i => $l) {
                $in = $l['input'];
                $order->lines()->create([
                    'item_id' => $l['item_id'], 'unit_id' => $l['unit_id'], 'qty' => $l['qty'], 'price' => $in['price'],
                    'disc1' => $in['disc1'] ?? 0, 'disc2' => $in['disc2'] ?? 0, 'disc3' => $in['disc3'] ?? 0,
                    'line_discount' => $in['line_discount'] ?? 0, 'net' => $calc['rows'][$i]['net'],
                ]);
            }

            foreach ($deposits as $d) {
                $order->deposits()->create($d);
            }

            $this->postDeposits($kind, $order, $deposits);

            return $order;
        });
    }

    /** Batalkan pesanan yang belum menjadi faktur; DP dikembalikan (jurnal dibalik). */
    public function cancel(string $kind, Model $order): void
    {
        DB::transaction(function () use ($kind, $order) {
            $order = self::config($kind)['model']::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== 'open') {
                StockLedger::fail('Pesanan sudah (sebagian) difakturkan; batalkan fakturnya terlebih dahulu.', 'order');
            }

            $this->unpostDeposits($kind, $order);
            $order->deposits()->delete();
            $order->delete();
        });
    }

    public static function config(string $kind): array
    {
        return match ($kind) {
            'sale' => ['model' => SaleOrder::class, 'fk' => 'customer_id', 'label' => 'Pesanan Jual', 'deposit_key' => 'customer_deposit'],
            'purchase' => ['model' => PurchaseOrder::class, 'fk' => 'supplier_id', 'label' => 'Pesanan Beli', 'deposit_key' => 'supplier_deposit'],
        };
    }

    /** @return array<int, array{date:string, method:string, bank_id:?int, amount:string}> */
    private function deposits(array $input, string $total, string $orderDate): array
    {
        $out = [];
        $sum = '0';

        foreach ($input as $d) {
            $amount = Decimal::round((string) ($d['amount'] ?? 0), 2);

            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            $method = (string) ($d['method'] ?? 'cash');

            if (! in_array($method, ['cash', 'debit', 'credit_card'], true)) {
                StockLedger::fail('Metode DP tidak dikenal.', 'deposits');
            }

            if (PaymentMethods::needsBank($method) && empty($d['bank_id'])) {
                StockLedger::fail('Bank wajib dipilih untuk DP kartu debit/kredit.', 'deposits');
            }

            $out[] = ['date' => $d['date'] ?? $orderDate, 'method' => $method, 'bank_id' => PaymentMethods::needsBank($method) ? (int) $d['bank_id'] : null, 'amount' => $amount];
            $sum = bcadd($sum, $amount, 2);
        }

        if (bccomp($sum, $total, 2) > 0) {
            StockLedger::fail("Total DP ({$sum}) melebihi total pesanan ({$total}).", 'deposits');
        }

        return $out;
    }

    private function postDeposits(string $kind, Model $order, array $deposits): void
    {
        if ($deposits === []) {
            return;
        }

        $control = AccountSetting::idFor(self::config($kind)['deposit_key']);
        $lines = [];
        $total = '0';

        foreach ($deposits as $d) {
            $cash = PaymentMethods::accountId($d['method'], $d['bank_id']);
            $lines[] = $kind === 'sale' ? ['account_id' => $cash, 'debit' => $d['amount']] : ['account_id' => $cash, 'credit' => $d['amount']];
            $total = bcadd($total, $d['amount'], 2);
        }

        $lines[] = $kind === 'sale' ? ['account_id' => $control, 'credit' => $total] : ['account_id' => $control, 'debit' => $total];

        $this->journal->handle($deposits[0]['date'], $lines, "{$kind}_order", $order->id, 'DP '.self::config($kind)['label'].' '.$order->number);
    }

    private function unpostDeposits(string $kind, Model $order): void
    {
        foreach (Journal::query()->activeFor("{$kind}_order", $order->id)->get() as $journal) {
            $this->reverse->handle($journal);
        }
    }
}
