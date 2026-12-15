<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Master\Models\Bank;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Master\Models\Customer;
use App\Support\Escpos\Escpos;
use App\Support\Escpos\ReceiptEscpos;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Master\Models\Unit;
use App\Domain\Sales\Actions\PostSale;
use App\Domain\Sales\Models\PosHeldCart;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Quote;
use App\Domain\Sales\SaleCalculator;
use App\Domain\Sales\SaleLines;
use App\Domain\Sales\SalesMenu;
use App\Domain\Settings\GeneralSettings;
use App\Domain\Settings\Models\Company;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function __construct(private PostSale $action) {}

    public function index(): Response
    {
        Gate::authorize('sales.pos.view');

        $stores = Department::query()->where('is_store', true)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Sales/Pos/Index', [
            'company' => Company::query()->whereKey(CurrentCompany::id())->value('name'),
            'departments' => $stores->isNotEmpty() ? $stores : Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMethods::options(),
            'defaultCustomerId' => GeneralSettings::defaultCustomerId(),
            'heldCount' => PosHeldCart::query()->count(),
        ]);
    }

    /** Pencarian tepat: barcode lebih dulu, lalu kode item. */
    public function scan(Request $request): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'customer_id' => ['nullable', TenantRule::exists('customers')],
            'department_id' => ['nullable', TenantRule::exists('departments')],
        ]);

        $code = trim($data['code']);
        $unitRow = ItemUnit::query()->where('barcode', $code)->first();
        $item = $unitRow
            ? Item::query()->find($unitRow->item_id)
            : Item::query()->whereRaw('LOWER(code) = ?', [Str::lower($code)])->first();

        if (! $item || $item->sell_status !== 'active') {
            return response()->json(['message' => 'Item tidak ditemukan.'], 404);
        }

        $unitId = $unitRow?->unit_id ?? $item->base_unit_id;
        $units = ItemUnit::query()->where('item_id', $item->id)->with('unit:id,name')->get();
        $customerId = ! empty($data['customer_id']) ? (int) $data['customer_id'] : null;

        $stock = null;

        if ($item->type === 'goods' && ! empty($data['department_id'])) {
            $stock = Decimal::trim((string) (StockBalance::query()
                ->where('item_id', $item->id)->where('department_id', $data['department_id'])->value('qty_base') ?? '0'));
        }

        return response()->json([
            'item_id' => (string) $item->id,
            'label' => "{$item->code} - {$item->name}",
            'unit_id' => (string) $unitId,
            'qty' => '1',
            'type' => $item->type,
            'track_serial' => (bool) $item->track_serial,
            'serials' => [],
            'stock' => $stock,
            'units' => $units->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all(),
        ] + Quote::for($item, $unitId, '1', $customerId));
    }

    /** Total pasti dari server sebelum pembayaran (pembulatan per baris dapat berbeda dari hitungan browser). */
    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        $data = $request->validate($this->cartRules());

        $level = $this->level((int) $data['customer_id']);
        $lines = SaleLines::resolve($this->cleanLines($data['lines']), $level);
        $calc = SaleCalculator::compute($lines, '0', GeneralSettings::decimalDigits());

        return response()->json([
            'total' => $calc['total'],
            'gross_total' => $calc['gross_total'],
            'lines' => array_map(fn ($r) => $r['total'], $calc['rows']),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        $data = $request->validate($this->cartRules() + [
            'due_days' => ['nullable', 'integer', 'between:0,100'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.method' => ['required', Rule::in(PaymentMethods::keys())],
            'payments.*.bank_id' => ['nullable', TenantRule::exists('banks')],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ]);

        $sale = $this->action->handle([
            'date' => now()->toDateString(), // tanggal dari server, bukan dari browser
            'customer_id' => $data['customer_id'],
            'department_id' => $data['department_id'],
            'due_days' => $data['due_days'] ?? null,
            'discount' => '0',
            'memo' => null,
            'lines' => $this->cleanLines($data['lines']), // harga dan diskon selalu otomatis
            'payments' => $data['payments'],
        ], null, 'pos');

        return response()->json($this->receiptData($sale));
    }

    public function receipt(int $id): JsonResponse
    {
        Gate::authorize('sales.pos.view');

        return response()->json($this->receiptData(Sale::query()->where('source', 'pos')->findOrFail($id)));
    }

    public function history(Request $request): Response
    {
        Gate::authorize('sales.pos.view');

        $search = trim((string) $request->query('search', ''));
        $cashiers = User::query()->ofCompany(CurrentCompany::id())->pluck('name', 'id');

        $rows = Sale::query()->with(['customer', 'payments'])->where('source', 'pos')
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'number' => $s->number,
                'date' => $s->date->toDateString(),
                'time' => $s->created_at?->format('H:i'),
                'cashier' => $cashiers[$s->created_by] ?? null,
                'customer' => $s->customer?->name,
                'methods' => $s->payments->pluck('method')->unique()->map(fn ($m) => PaymentMethods::LABELS[$m])->implode(' + '),
                'total' => $s->total,
            ]);

        return Inertia::render('Sales/Pos/History', [
            'entities' => SalesMenu::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'can' => ['delete' => Gate::allows('sales.pos.delete')],
        ]);
    }

    public function cancel(int $id): RedirectResponse
    {
        Gate::authorize('sales.pos.delete');

        $this->action->cancel(Sale::query()->where('source', 'pos')->findOrFail($id));

        return back()->with('success', 'Penjualan kasir dibatalkan.');
    }

    // ---- keranjang tertunda (BR-17) ----

    public function held(): JsonResponse
    {
        Gate::authorize('sales.pos.view');

        $cashiers = User::query()->ofCompany(CurrentCompany::id())->pluck('name', 'id');

        return response()->json(PosHeldCart::query()->orderBy('id')->get()->map(fn (PosHeldCart $c) => [
            'id' => $c->id,
            'note' => $c->note,
            'cashier' => $cashiers[$c->cashier_id] ?? null,
            'created' => $c->created_at->format('d/m H:i'),
            'lines' => count($c->payload['lines'] ?? []),
        ])->all());
    }

    public function hold(Request $request): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:200'],
            'lines.*.label' => ['required', 'string', 'max:300'],
            'lines.*.track_serial' => ['nullable', 'boolean'],
            'lines.*.serials' => ['nullable', 'array', 'max:2000'],
            'lines.*.serials.*' => ['string', 'max:100'],

            'lines.*.units' => ['nullable', 'array'],
            'lines.*.units.*.unit_id' => ['required', 'integer'],
            'lines.*.units.*.name' => ['required', 'string', 'max:100'],
        ] + $this->cartRules());

        $cart = PosHeldCart::create([
            'cashier_id' => auth()->id(),
            'note' => $data['note'] ?? null,
            'payload' => [
                'customer_id' => $data['customer_id'],
                'department_id' => $data['department_id'],
                'lines' => array_map(fn ($l) => Arr::only($l, ['item_id', 'unit_id', 'qty', 'label', 'units', 'serials', 'track_serial']), $data['lines']),
            ],
        ]);

        return response()->json(['id' => $cart->id, 'count' => PosHeldCart::query()->count()]);
    }

    /** Mengambil sekaligus menghapus, sehingga dua kasir tidak bisa melanjutkan keranjang yang sama. */
    public function resume(int $id): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        return DB::transaction(function () use ($id) {
            $cart = PosHeldCart::query()->lockForUpdate()->findOrFail($id);
            $payload = $cart->payload;
            $cart->delete();

            return response()->json($payload);
        });
    }

    public function discard(int $id): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        PosHeldCart::query()->findOrFail($id)->delete();

        return response()->json(['count' => PosHeldCart::query()->count()]);
    }

    // ---- pembantu ----

    private function cartRules(): array
    {
        return [
            'customer_id' => ['required', TenantRule::exists('customers', 'id', ['is_active' => true])],
            'department_id' => ['required', TenantRule::exists('departments')],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['required', TenantRule::exists('items')],
            'lines.*.unit_id' => ['required', TenantRule::exists('units')],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'lines.*.serials' => ['nullable', 'array', 'max:2000'],
            'lines.*.serials.*' => ['string', 'max:100'],
        ];
    }

    /** Hanya item, satuan, dan jumlah; harga dan diskon tidak pernah diterima dari browser kasir. */
    private function cleanLines(array $lines): array
    {
        return array_map(fn ($l) => Arr::only($l, ['item_id', 'unit_id', 'qty', 'serials']), $lines);
    }

    private function level(int $customerId): int
    {
        $groupId = Customer::query()->whereKey($customerId)->value('group_id');

        return (int) ($groupId ? CustomerGroup::query()->whereKey($groupId)->value('level') : 1) ?: 1;
    }

    /** Struk dalam byte ESC/POS (base64) untuk dikirim browser ke printer termal. */
    public function escpos(Request $request, int $id): JsonResponse
    {
        Gate::authorize('sales.pos.view');

        $o = $request->validate([
            'cols' => ['nullable', 'integer', 'between:20,64'], 'drawer' => ['nullable', 'boolean'],
            'tendered' => ['nullable', 'numeric', 'min:0'], 'change' => ['nullable', 'numeric', 'min:0'],
        ]);
        $sale = Sale::query()->findOrFail($id);
        $bytes = ReceiptEscpos::render($this->receiptData($sale), (int) ($o['cols'] ?? 32), (bool) ($o['drawer'] ?? false),
            isset($o['tendered']) ? (string) $o['tendered'] : null, isset($o['change']) ? (string) $o['change'] : null);

        return response()->json(['data' => base64_encode($bytes)]);
    }

    /** Layar pelanggan: halaman pasif yang menampilkan keranjang dari jendela kasir (BroadcastChannel). */
    public function display(): Response
    {
        Gate::authorize('sales.pos.view');

        return Inertia::render('Sales/Pos/Display', ['company' => Company::query()->find(CurrentCompany::id())?->name]);
    }

    /** Perintah buka laci uang (tanpa mencetak). */
    public function drawer(): JsonResponse
    {
        Gate::authorize('sales.pos.create');

        return response()->json(['data' => base64_encode((new Escpos(32))->drawer()->bytes())]);
    }

    private function receiptData(Sale $sale): array
    {
        $sale->load(['lines', 'payments', 'customer', 'department']);

        $items = Item::withTrashed()->whereIn('id', $sale->lines->pluck('item_id'))->pluck('name', 'id');
        $units = Unit::withTrashed()->whereIn('id', $sale->lines->pluck('unit_id'))->pluck('name', 'id');
        $company = Company::query()->find(CurrentCompany::id());
        $serials = SerialLedger::forSource('sale', $sale->id);

        return [
            'id' => $sale->id,
            'company' => ['name' => $company?->name, 'address' => $company?->address, 'phone' => $company?->phone],
            'number' => $sale->number,
            'date' => $sale->date->format('d/m/Y'),
            'time' => $sale->created_at?->format('H:i'),
            'cashier' => User::query()->whereKey($sale->created_by)->value('name'),
            'customer' => $sale->customer?->name,
            'department' => $sale->department?->name,
            'lines' => $sale->lines->map(fn ($l) => [
                'name' => $items[$l->item_id] ?? '-',
                'qty' => Decimal::trim($l->qty),
                'unit' => $units[$l->unit_id] ?? '',
                'price' => Decimal::trim($l->price),
                'total' => $l->total,
                'serials' => $serials[(string) $l->id] ?? [],
            ])->all(),
            'gross_total' => $sale->gross_total,
            'discount' => bcsub($sale->gross_total, $sale->total, 2),
            'total' => $sale->total,
            'payments' => $sale->payments->map(fn ($p) => ['label' => PaymentMethods::LABELS[$p->method], 'amount' => $p->amount])->all(),
        ];
    }
}