<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Master\Models\Salesperson;
use App\Domain\Orders\Models\SaleOrder;
use App\Domain\Sales\Models\CustomerPoint;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Sales\Actions\PostSale;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Quote;
use App\Domain\Sales\SalesMenu;
use App\Domain\Settings\GeneralSettings;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function __construct(private PostSale $action) {}

    public function index(Request $request): Response
    {
        Gate::authorize('sales.sale.view');

        $search = trim((string) $request->query('search', ''));

        $rows = Sale::query()->with(['customer', 'payments'])
            ->where('source', 'back_office')
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'number' => $s->number,
                'date' => $s->date->toDateString(),
                'customer' => $s->customer?->name,
                'methods' => $s->payments->pluck('method')->unique()->map(fn ($m) => PaymentMethods::LABELS[$m])->implode(' + '),
                'total' => $s->total,
            ]);

        return Inertia::render('Sales/Sales/Index', [
            'entities' => SalesMenu::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'can' => [
                'create' => Gate::allows('sales.sale.create'),
                'update' => Gate::allows('sales.sale.update'),
                'delete' => Gate::allows('sales.sale.delete'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('sales.sale.create');

        return $this->form($request->filled('order') ? $this->fromOrder((int) $request->query('order')) : null);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('sales.sale.update');

        return $this->form($this->formData(Sale::query()->where('source', 'back_office')->findOrFail($id)));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('sales.sale.create');

        $this->action->handle($request->validate($this->rules()));

        return redirect()->route('sales.documents.index')->with('success', 'Penjualan disimpan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('sales.sale.update');

        $sale = Sale::query()->where('source', 'back_office')->findOrFail($id);
        $this->action->handle($request->validate($this->rules()), $sale);

        return redirect()->route('sales.documents.index')->with('success', 'Penjualan diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('sales.sale.delete');

        $this->action->cancel(Sale::query()->where('source', 'back_office')->findOrFail($id));

        return back()->with('success', 'Penjualan dibatalkan.');
    }

    /** Harga dan diskon bawaan sebuah baris (BR-02, BR-03); dipakai layar penjualan dan kasir. */
    public function quote(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['sales.sale.create', 'sales.sale.update', 'sales.pos.create', 'sales.sale_order.create', 'sales.sale_order.update']), 403);

        $data = $request->validate([
            'item_id' => ['required', TenantRule::exists('items')],
            'unit_id' => ['required', TenantRule::exists('units')],
            'qty' => ['required', 'numeric', 'gt:0'],
            'customer_id' => ['nullable', TenantRule::exists('customers')],
        ]);

        $item = Item::query()->findOrFail($data['item_id']);
        $customerId = ! empty($data['customer_id']) ? (int) $data['customer_id'] : null;

        return response()->json(Quote::for($item, (int) $data['unit_id'], (string) $data['qty'], $customerId));
    }

    private function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'customer_id' => ['required', TenantRule::exists('customers', 'id', ['is_active' => true])],
            'department_id' => ['required', TenantRule::exists('departments')],
            'due_days' => ['nullable', 'integer', 'between:0,100'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'memo' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.order_line_id' => ['nullable', 'integer'],
            'lines.*.item_id' => ['required', TenantRule::exists('items')],
            'lines.*.unit_id' => ['required', TenantRule::exists('units')],
            'lines.*.serials' => ['nullable', 'array', 'max:2000'],
            'lines.*.serials.*' => ['string', 'max:100'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.disc1' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.disc2' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.disc3' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.line_discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'salespeople' => ['nullable', 'array', 'max:4'],
            'salespeople.*.salesperson_id' => ['nullable', TenantRule::exists('salespersons')],
            'salespeople.*.share_pct' => ['nullable', 'numeric', 'between:0,100'],
            'redeem_points' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'order_id' => ['nullable', TenantRule::exists('sale_orders')],
            'payments' => ['nullable', 'array', 'max:10'],
            'payments.*.method' => ['required', Rule::in(PaymentMethods::keys())],
            'payments.*.bank_id' => ['nullable', TenantRule::exists('banks')],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }

    private function form(?array $doc): Response
    {
        return Inertia::render('Sales/Sales/Form', [
            'doc' => $doc,
            'customers' => $this->customerOptions(),
            'salespeople' => Salesperson::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMethods::options(),
            'defaultCustomerId' => GeneralSettings::defaultCustomerId(),
            'defaultDueDays' => GeneralSettings::defaultDueDays(),
            'entities' => SalesMenu::tabs(),
        ]);
    }

    /** Pelanggan aktif beserta saldo poin dan nilai poin grupnya (untuk tukar poin, BR-10). */
    private function customerOptions(): array
    {
        $balances = CustomerPoint::query()->selectRaw('customer_id, SUM(points) AS p')->groupBy('customer_id')->pluck('p', 'customer_id');
        $groups = CustomerGroup::query()->get(['id', 'point_mode', 'point_value'])->keyBy('id');

        return Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'code', 'name', 'group_id'])
            ->map(fn ($c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name,
                'points' => (int) ($balances[$c->id] ?? 0),
                'point_value' => ($g = $groups->get($c->group_id)) && $g->point_mode !== 'none' ? Decimal::trim($g->point_value) : '0',
            ])->all();
    }

    /** Pesanan terbuka dijadikan draf faktur: harga dan diskon pesanan dibawa apa adanya (BR-09). */
    private function fromOrder(int $orderId): array
    {
        $o = SaleOrder::query()->with(['lines', 'deposits'])->findOrFail($orderId);
        abort_if(! in_array($o->status, ['open', 'partial'], true), 403, 'Pesanan sudah menjadi faktur.');

        $doc = $this->orderDoc($o);
        $units = $this->unitsFor($o->lines->pluck('item_id')->all());
        $doc['lines'] = $o->lines->filter(fn ($l) => bccomp($l->qty, $l->qty_done, 4) > 0)->map(function ($l) use ($units) {
            $row = $this->lineData($l, $units);
            $row['qty'] = Decimal::trim(bcsub($l->qty, $l->qty_done, 4)); // hanya sisa yang belum difakturkan
            $row['order_line_id'] = (string) $l->id;

            return $row;
        })->values()->all();

        return $doc + ['payments' => [['method' => 'cash', 'bank_id' => '', 'amount' => '']]];
    }

    private function orderDoc(SaleOrder $o): array
    {
        return [
            'date' => now()->toDateString(), 'customer_id' => (string) $o->customer_id, 'department_id' => (string) $o->department_id,
            'due_days' => '', 'discount' => Decimal::trim($o->discount), 'memo' => $o->memo ?? '', 'salespeople' => [], 'redeem_points' => '',
            'order_id' => (string) $o->id, 'order_number' => $o->number, 'deposit' => Decimal::trim(bcsub($o->depositTotal(), $o->deposit_used, 2)),
        ];
    }

    private function unitsFor(array $itemIds)
    {
        return ItemUnit::query()->whereIn('item_id', $itemIds)->with('unit:id,name')->get()->groupBy('item_id');
    }

    private function lineData($l, $units): array
    {
        $item = Item::query()->find($l->item_id, ['id', 'code', 'name', 'track_serial']);

        return [
            'item_id' => (string) $l->item_id, 'label' => $item->code.' - '.$item->name, 'unit_id' => (string) $l->unit_id,
            'qty' => Decimal::trim($l->qty), 'price' => Decimal::trim($l->price), 'disc1' => Decimal::trim($l->disc1), 'disc2' => Decimal::trim($l->disc2),
            'disc3' => Decimal::trim($l->disc3), 'line_discount' => Decimal::trim($l->line_discount),
            'track_serial' => (bool) $item->track_serial, 'serials' => [],
            'units' => $units->get($l->item_id, collect())->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all(),
        ];
    }

    private function formData(Sale $s): array
    {
        $s->load(['lines', 'payments', 'salespeople']);
        $redeemed = abs((int) CustomerPoint::query()->where('sale_id', $s->id)->where('type', 'redeem')->sum('points'));

        $itemIds = $s->lines->pluck('item_id')->unique()->all();
        $items = Item::query()->whereIn('id', $itemIds)->get(['id', 'code', 'name', 'track_serial'])->keyBy('id');
        $units = ItemUnit::query()->whereIn('item_id', $itemIds)->with('unit:id,name')->get()->groupBy('item_id');
        $serials = SerialLedger::forSource('sale', $s->id);

        return [
            'id' => $s->id,
            'number' => $s->number,
            'date' => $s->date->toDateString(),
            'customer_id' => (string) $s->customer_id,
            'department_id' => (string) $s->department_id,
            'due_days' => $s->due_date ? (string) (int) abs(round($s->date->diffInDays($s->due_date))) : '',
            'discount' => Decimal::trim($s->discount),
            'memo' => $s->memo ?? '',
            'salespeople' => $s->salespeople->map(fn ($x) => ['salesperson_id' => (string) $x->salesperson_id, 'share_pct' => Decimal::trim($x->share_pct)])->values()->all(),
            'redeem_points' => $redeemed > 0 ? (string) $redeemed : '',
            'order_id' => $s->order_id ? (string) $s->order_id : '',
            'order_number' => $s->order_id ? (string) SaleOrder::query()->whereKey($s->order_id)->value('number') : '',
            'deposit' => Decimal::trim($s->order_id ? bcadd(bcsub((string) (SaleOrder::query()->whereKey($s->order_id)->first()?->depositTotal() ?? '0'), (string) (SaleOrder::query()->whereKey($s->order_id)->value('deposit_used') ?? '0'), 2), $s->deposit_applied, 2) : '0'),
            'lines' => $s->lines->map(fn ($l) => [
                'item_id' => (string) $l->item_id,
                'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name,
                'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim($l->qty),
                'price' => Decimal::trim($l->price),
                'disc1' => Decimal::trim($l->disc1),
                'disc2' => Decimal::trim($l->disc2),
                'disc3' => Decimal::trim($l->disc3),
                'line_discount' => Decimal::trim($l->line_discount),
                'order_line_id' => $l->order_line_id ? (string) $l->order_line_id : '',
                'track_serial' => (bool) $items[$l->item_id]->track_serial,
                'serials' => $serials[(string) $l->id] ?? [],
                'units' => $units->get($l->item_id, collect())->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all(),
            ])->values()->all(),
            'payments' => $s->payments->map(fn ($p) => [
                'method' => $p->method,
                'bank_id' => (string) ($p->bank_id ?? ''),
                'amount' => Decimal::trim($p->amount),
            ])->values()->all(),
        ];
    }
}
