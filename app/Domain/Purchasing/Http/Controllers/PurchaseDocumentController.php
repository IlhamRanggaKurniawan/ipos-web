<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Master\Models\Supplier;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Orders\Models\PurchaseOrder;
use App\Domain\Purchasing\Actions\PostPurchase;
use App\Domain\Purchasing\Actions\PostPurchaseReturn;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\PurchaseLine;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\PurchasingMenu;
use App\Domain\Settings\GeneralSettings;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseDocumentController extends Controller
{
    private const KINDS = [
        'purchases' => ['label' => 'Pembelian', 'form' => 'purchase'],
        'returns' => ['label' => 'Retur Beli', 'form' => 'purchase_return'],
    ];

    private const REFUND = ['cash' => 'Kas', 'bank' => 'Bank', 'payable' => 'Potong hutang'];

    public function __construct(private PostPurchase $purchase, private PostPurchaseReturn $return) {}

    public function index(Request $request, string $kind): Response
    {
        $cfg = $this->config($kind);
        Gate::authorize("purchasing.{$cfg['form']}.view");

        $search = trim((string) $request->query('search', ''));

        $rows = $this->model($kind)::query()->with('supplier')
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (Model $d) => [
                'id' => $d->id,
                'number' => $d->number,
                'date' => $d->date->toDateString(),
                'supplier' => $d->supplier?->name,
                'method' => $kind === 'purchases' ? PaymentMethods::LABELS[$d->payment_method] : self::REFUND[$d->refund_method],
                'due' => $kind === 'purchases' ? $d->due_date?->toDateString() : null,
                'total' => $d->total,
            ]);

        return Inertia::render('Purchasing/Documents/Index', [
            'kind' => $kind,
            'label' => $cfg['label'],
            'entities' => PurchasingMenu::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'can' => [
                'create' => Gate::allows("purchasing.{$cfg['form']}.create"),
                'update' => Gate::allows("purchasing.{$cfg['form']}.update"),
                'delete' => Gate::allows("purchasing.{$cfg['form']}.delete"),
            ],
        ]);
    }

    public function create(Request $request, string $kind): Response
    {
        $cfg = $this->config($kind);
        Gate::authorize("purchasing.{$cfg['form']}.create");

        return $this->form($kind, $kind === 'purchases' && $request->filled('order') ? $this->fromOrder((int) $request->query('order')) : null);
    }

    public function edit(string $kind, int $id): Response
    {
        $cfg = $this->config($kind);
        Gate::authorize("purchasing.{$cfg['form']}.update");

        $doc = $this->model($kind)::query()->findOrFail($id);

        return $this->form($kind, $kind === 'purchases' ? $this->purchaseData($doc) : $this->returnData($doc));
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $cfg = $this->config($kind);
        Gate::authorize("purchasing.{$cfg['form']}.create");

        $this->save($kind, $request->validate($this->rules($kind)), null);

        return redirect()->route('purchasing.documents.index', $kind)->with('success', $cfg['label'].' disimpan.');
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        $cfg = $this->config($kind);
        Gate::authorize("purchasing.{$cfg['form']}.update");

        $doc = $this->model($kind)::query()->findOrFail($id);
        $this->save($kind, $request->validate($this->rules($kind)), $doc);

        return redirect()->route('purchasing.documents.index', $kind)->with('success', $cfg['label'].' diperbarui.');
    }

    public function destroy(string $kind, int $id): RedirectResponse
    {
        $cfg = $this->config($kind);
        Gate::authorize("purchasing.{$cfg['form']}.delete");

        $doc = $this->model($kind)::query()->findOrFail($id);
        $kind === 'purchases' ? $this->purchase->cancel($doc) : $this->return->cancel($doc);

        return back()->with('success', $cfg['label'].' dibatalkan.');
    }

    /** Pembelian milik supplier (untuk memilih pembelian asal retur). */
    public function supplierPurchases(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.purchase_return.create');

        $data = $request->validate(['supplier_id' => ['required', TenantRule::exists('suppliers')]]);

        return response()->json(
            Purchase::query()->where('supplier_id', $data['supplier_id'])
                ->orderByDesc('date')->orderByDesc('id')->limit(50)
                ->get(['id', 'number', 'date', 'department_id', 'payment_method', 'total'])
                ->map(fn (Purchase $p) => [
                    'id' => $p->id,
                    'label' => "{$p->number} · {$p->date->toDateString()} · ".Decimal::trim($p->total),
                    'department_id' => $p->department_id,
                    'payment_method' => $p->payment_method,
                ])->all()
        );
    }

    /** Baris pembelian yang masih dapat diretur, jumlah dalam satuan pembelian. */
    public function purchaseLines(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.purchase_return.create');

        $data = $request->validate(['purchase_id' => ['required', TenantRule::exists('purchases')]]);

        $lines = PurchaseLine::query()->where('purchase_id', $data['purchase_id'])->orderBy('id')->get();
        $returned = PostPurchaseReturn::returnedBase($lines->pluck('id')->all());
        [$items, $units] = $this->lineLookups($lines->pluck('item_id')->unique()->all());

        return response()->json($lines->map(function (PurchaseLine $l) use ($returned, $items, $units) {
            $left = bcsub($l->qty_base, $returned->get($l->id, '0'), 4);

            if (bccomp($left, '0', 4) <= 0) {
                return null;
            }

            return [
                'item_id' => (string) $l->item_id,
                'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name,
                'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim(Decimal::round(bcdiv(bcmul($left, $l->qty, 10), $l->qty_base, 10), 4)),
                'purchase_line_id' => (string) $l->id,
                'track_serial' => (bool) $items[$l->item_id]->track_serial,
                'serials' => [],
                'units' => $this->unitsOf($units, $l->item_id),
            ];
        })->filter()->values()->all());
    }

    private function config(string $kind): array
    {
        return self::KINDS[$kind] ?? abort(404);
    }

    private function model(string $kind): string
    {
        return $kind === 'purchases' ? Purchase::class : PurchaseReturn::class;
    }

    private function save(string $kind, array $data, ?Model $doc): Model
    {
        return $kind === 'purchases' ? $this->purchase->handle($data, $doc) : $this->return->handle($data, $doc);
    }

    private function rules(string $kind): array
    {
        $lineExists = ['required', TenantRule::exists('items', 'id', ['type' => 'goods'])];
        $unitExists = ['required', TenantRule::exists('units')];

        $common = [
            'date' => ['required', 'date'],
            'supplier_id' => ['required', TenantRule::exists('suppliers', 'id', ['is_active' => true])],
            'department_id' => ['required', TenantRule::exists('departments')],
            'memo' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.item_id' => $lineExists,
            'lines.*.order_line_id' => ['nullable', 'integer'],
            'lines.*.unit_id' => $unitExists,
        ];

        if ($kind === 'purchases') {
            return $common + [
                'payment_method' => ['required', Rule::in(PaymentMethods::keys())],
                'bank_id' => ['nullable', 'required_if:payment_method,debit,credit_card', TenantRule::exists('banks')],
                'due_days' => ['nullable', 'integer', 'between:0,100'],
                'supplier_invoice' => ['nullable', 'string', 'max:50'],
                'order_id' => ['nullable', TenantRule::exists('purchase_orders')],
                'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
                'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
                'lines.*.serials' => ['nullable', 'array', 'max:2000'],
                'lines.*.serials.*' => ['string', 'max:100'],
                'lines.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
                'lines.*.disc1' => ['nullable', 'numeric', 'between:0,100'],
                'lines.*.disc2' => ['nullable', 'numeric', 'between:0,100'],
                'lines.*.disc3' => ['nullable', 'numeric', 'between:0,100'],
            ];
        }

        return $common + [
            'purchase_id' => ['nullable', TenantRule::exists('purchases')],
            'refund_method' => ['required', Rule::in(array_keys(self::REFUND))],
            'bank_id' => ['nullable', 'required_if:refund_method,bank', TenantRule::exists('banks')],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'lines.*.serials' => ['nullable', 'array', 'max:2000'],
            'lines.*.serials.*' => ['string', 'max:100'],
            'lines.*.purchase_line_id' => [
                'nullable',
                Rule::exists('purchase_lines', 'id')->where('company_id', CurrentCompany::id()),
            ],
        ];
    }

    private function form(string $kind, ?array $doc): Response
    {
        $props = [
            'doc' => $doc,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'entities' => PurchasingMenu::tabs(),
        ];

        if ($kind === 'purchases') {
            return Inertia::render('Purchasing/Purchases/Form', $props + [
                'methods' => PaymentMethods::options(),
                'defaultDueDays' => GeneralSettings::defaultDueDays(),
            ]);
        }

        return Inertia::render('Purchasing/Returns/Form', $props);
    }

    private function purchaseData(Purchase $p): array
    {
        $p->load('lines');
        [$items, $units] = $this->lineLookups($p->lines->pluck('item_id')->unique()->all());
        $serials = SerialLedger::forSource('purchase', $p->id);

        return [
            'id' => $p->id,
            'number' => $p->number,
            'date' => $p->date->toDateString(),
            'supplier_id' => (string) $p->supplier_id,
            'department_id' => (string) $p->department_id,
            'payment_method' => $p->payment_method,
            'bank_id' => (string) ($p->bank_id ?? ''),
            'due_days' => $p->due_date ? (string) (int) abs(round($p->date->diffInDays($p->due_date))) : '',
            'supplier_invoice' => $p->supplier_invoice ?? '',
            'order_id' => $p->order_id ? (string) $p->order_id : '',
            'order_number' => $p->order_id ? (string) PurchaseOrder::query()->whereKey($p->order_id)->value('number') : '',
            'deposit' => Decimal::trim($p->order_id ? bcadd(bcsub((string) (PurchaseOrder::query()->whereKey($p->order_id)->first()?->depositTotal() ?? '0'), (string) (PurchaseOrder::query()->whereKey($p->order_id)->value('deposit_used') ?? '0'), 2), $p->deposit_applied, 2) : '0'),
            'discount' => Decimal::trim($p->discount),
            'memo' => $p->memo ?? '',
            'lines' => $p->lines->map(fn ($l) => [
                'item_id' => (string) $l->item_id,
                'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name,
                'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim($l->qty),
                'price' => Decimal::trim($l->price),
                'disc1' => Decimal::trim($l->disc1),
                'disc2' => Decimal::trim($l->disc2),
                'disc3' => Decimal::trim($l->disc3),
                'order_line_id' => $l->order_line_id ? (string) $l->order_line_id : '',
                'track_serial' => (bool) $items[$l->item_id]->track_serial,
                'serials' => $serials[(string) $l->id] ?? [],
                'units' => $this->unitsOf($units, $l->item_id),
            ])->values()->all(),
        ];
    }

    /** BR-09: pesanan beli terbuka dijadikan draf faktur; DP-nya mengurangi hutang. */
    private function fromOrder(int $orderId): array
    {
        $o = PurchaseOrder::query()->with('lines')->findOrFail($orderId);
        abort_if(! in_array($o->status, ['open', 'partial'], true), 403, 'Pesanan sudah menjadi faktur.');
        [$items, $units] = $this->lineLookups($o->lines->pluck('item_id')->unique()->all());

        return [
            'date' => now()->toDateString(), 'supplier_id' => (string) $o->supplier_id, 'department_id' => (string) $o->department_id,
            'payment_method' => 'cash', 'bank_id' => '', 'due_days' => '', 'supplier_invoice' => '',
            'order_id' => (string) $o->id, 'order_number' => $o->number, 'deposit' => Decimal::trim(bcsub($o->depositTotal(), $o->deposit_used, 2)),
            'discount' => Decimal::trim($o->discount), 'memo' => $o->memo ?? '',
            'lines' => $o->lines->filter(fn ($l) => bccomp($l->qty, $l->qty_done, 4) > 0)->map(fn ($l) => [
                'order_line_id' => (string) $l->id,
                'item_id' => (string) $l->item_id, 'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name, 'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim(bcsub($l->qty, $l->qty_done, 4)), 'price' => Decimal::trim($l->price), 'disc1' => Decimal::trim($l->disc1),
                'disc2' => Decimal::trim($l->disc2), 'disc3' => Decimal::trim($l->disc3), 'track_serial' => (bool) $items[$l->item_id]->track_serial, 'serials' => [], 'units' => $this->unitsOf($units, $l->item_id),
            ])->values()->all(),
        ];
    }

    private function returnData(PurchaseReturn $r): array
    {
        $r->load('lines');
        [$items, $units] = $this->lineLookups($r->lines->pluck('item_id')->unique()->all());
        $serials = SerialLedger::forSource('purchase_return', $r->id);

        return [
            'id' => $r->id,
            'number' => $r->number,
            'date' => $r->date->toDateString(),
            'supplier_id' => (string) $r->supplier_id,
            'department_id' => (string) $r->department_id,
            'purchase_id' => (string) ($r->purchase_id ?? ''),
            'refund_method' => $r->refund_method,
            'bank_id' => (string) ($r->bank_id ?? ''),
            'memo' => $r->memo ?? '',
            'lines' => $r->lines->map(fn ($l) => [
                'item_id' => (string) $l->item_id,
                'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name,
                'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim($l->qty),
                'purchase_line_id' => (string) ($l->purchase_line_id ?? ''),
                'track_serial' => (bool) $items[$l->item_id]->track_serial,
                'serials' => $serials['i'.$l->item_id] ?? [],
                'units' => $this->unitsOf($units, $l->item_id),
            ])->values()->all(),
        ];
    }

    private function lineLookups(array $itemIds): array
    {
        $items = Item::query()->whereIn('id', $itemIds)->get(['id', 'code', 'name', 'track_serial'])->keyBy('id');
        $units = ItemUnit::query()->whereIn('item_id', $itemIds)->with('unit:id,name')->get()->groupBy('item_id');

        return [$items, $units];
    }

    private function unitsOf($units, int $itemId): array
    {
        return $units->get($itemId, collect())->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all();
    }
}