<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\Department;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Unit;
use App\Domain\Sales\Actions\PostSaleReturn;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleLine;
use App\Domain\Sales\Models\SaleReturn;
use App\Domain\Sales\Models\SaleReturnLine;
use App\Domain\Sales\SalesMenu;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SaleReturnController extends Controller
{
    private const REFUND = ['cash' => 'Kas', 'bank' => 'Bank', 'receivable' => 'Potong piutang'];

    public function __construct(private PostSaleReturn $action) {}

    public function index(Request $request): Response
    {
        Gate::authorize('sales.sale_return.view');

        $search = trim((string) $request->query('search', ''));

        $rows = SaleReturn::query()->with(['customer', 'sale'])
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (SaleReturn $r) => [
                'id' => $r->id,
                'cells' => [
                    $r->number, $r->date->toDateString(), $r->customer?->name, $r->sale?->number,
                    self::REFUND[$r->refund_method], Decimal::money($r->total),
                ],
            ]);

        return Inertia::render('Sales/Documents/Index', [
            'title' => 'Retur Jual',
            'active' => 'returns',
            'entities' => SalesMenu::tabs(),
            'columns' => [
                ['label' => 'Nomor'], ['label' => 'Tanggal'], ['label' => 'Pelanggan'], ['label' => 'Penjualan asal'],
                ['label' => 'Pengembalian'], ['label' => 'Total', 'right' => true],
            ],
            'rows' => $rows,
            'filters' => ['search' => $search],
            'searchPlaceholder' => 'Nomor retur',
            'urls' => [
                'index' => route('sales.returns.index'),
                'create' => route('sales.returns.create'),
                'edit' => route('sales.returns.edit', 0),
                'destroy' => route('sales.returns.destroy', 0),
            ],
            'cancelText' => 'Batalkan retur jual ini? Stok dan jurnalnya akan dibalik.',
            'can' => [
                'create' => Gate::allows('sales.sale_return.create'),
                'update' => Gate::allows('sales.sale_return.update'),
                'delete' => Gate::allows('sales.sale_return.delete'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('sales.sale_return.create');

        return $this->form(null);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('sales.sale_return.update');

        $r = SaleReturn::query()->findOrFail($id);

        return $this->form([
            'id' => $r->id,
            'number' => $r->number,
            'date' => $r->date->toDateString(),
            'customer_id' => (string) $r->customer_id,
            'department_id' => (string) $r->department_id,
            'sale_id' => (string) $r->sale_id,
            'refund_method' => $r->refund_method,
            'bank_id' => (string) ($r->bank_id ?? ''),
            'memo' => $r->memo ?? '',
            'rows' => [], // diisi dari endpoint saleLines (menyertakan jumlah retur ini)
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('sales.sale_return.create');

        $this->action->handle($request->validate($this->rules()));

        return redirect()->route('sales.returns.index')->with('success', 'Retur jual disimpan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('sales.sale_return.update');

        $this->action->handle($request->validate($this->rules()), SaleReturn::query()->findOrFail($id));

        return redirect()->route('sales.returns.index')->with('success', 'Retur jual diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('sales.sale_return.delete');

        $this->action->cancel(SaleReturn::query()->findOrFail($id));

        return back()->with('success', 'Retur jual dibatalkan.');
    }

    /** Penjualan terbaru milik pelanggan (untuk memilih penjualan asal). */
    public function customerSales(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['sales.sale_return.create', 'sales.sale_return.update']), 403);

        $data = $request->validate(['customer_id' => ['required', TenantRule::exists('customers')]]);

        $sales = Sale::query()->where('customer_id', $data['customer_id'])
            ->orderByDesc('date')->orderByDesc('id')->limit(50)->get(['id', 'number', 'date', 'department_id', 'total']);

        $credit = Receivable::query()->whereIn('sale_id', $sales->pluck('id'))->pluck('sale_id')->flip();

        return response()->json($sales->map(fn (Sale $s) => [
            'id' => $s->id,
            'label' => "{$s->number} · {$s->date->toDateString()} · ".Decimal::money($s->total),
            'department_id' => $s->department_id,
            'has_receivable' => $credit->has($s->id),
        ])->all());
    }

    /** Baris penjualan yang masih dapat diretur (jumlah dalam satuan penjualan). */
    /** Serial yang terjual pada baris penjualan dan belum diretur (ditambah yang diretur oleh retur yang sedang diubah). */
    private function soldSerials(int $saleLineId, ?int $returnId): array
    {
        return \Illuminate\Support\Facades\DB::table('item_serials as s')
            ->join('item_serial_events as e', 'e.serial_id', '=', 's.id')
            ->where('s.company_id', \App\Support\Tenancy\CurrentCompany::id())
            ->where('e.type', 'issue')->where('e.source_type', 'sale')->where('e.line_id', $saleLineId)
            ->where(function ($q) use ($returnId) {
                $q->where('s.status', 'sold');

                if ($returnId) {
                    $q->orWhereExists(fn ($x) => $x->selectRaw('1')->from('item_serial_events as r')->whereColumn('r.serial_id', 's.id')
                        ->where('r.type', 'return_in')->where('r.source_type', 'sale_return')->where('r.source_id', $returnId));
                }
            })->orderBy('s.serial')->pluck('s.serial')->all();
    }

    public function saleLines(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['sales.sale_return.create', 'sales.sale_return.update']), 403);

        $data = $request->validate([
            'sale_id' => ['required', TenantRule::exists('sales')],
            'return_id' => ['nullable', 'integer'],
        ]);

        $lines = SaleLine::query()->where('sale_id', $data['sale_id'])->orderBy('id')->get();
        [$returned] = PostSaleReturn::returned($lines->pluck('id')->all(), $data['return_id'] ?? null);

        $own = ! empty($data['return_id'])
            ? SaleReturnLine::query()->where('return_id', $data['return_id'])->pluck('qty', 'sale_line_id')
            : collect();

        $items = Item::withTrashed()->whereIn('id', $lines->pluck('item_id'))->get(['id', 'code', 'name', 'track_serial'])->keyBy('id');
        $mine = ! empty($data['return_id']) ? SerialLedger::forSource('sale_return', (int) $data['return_id']) : [];
        $ownLineIds = ! empty($data['return_id']) ? SaleReturnLine::query()->where('return_id', $data['return_id'])->pluck('id', 'sale_line_id') : collect();
        $units = Unit::withTrashed()->whereIn('id', $lines->pluck('unit_id'))->pluck('name', 'id');

        return response()->json($lines->map(function (SaleLine $l) use ($returned, $own, $items, $units, $mine, $ownLineIds, $data) {
            $left = bcsub($l->qty_base, (string) $returned->get($l->id, '0'), 4);

            if (bccomp($left, '0', 4) <= 0) {
                return null;
            }

            return [
                'sale_line_id' => (string) $l->id,
                'track_serial' => (bool) $items[$l->item_id]->track_serial,
                'serial_options' => $items[$l->item_id]->track_serial ? $this->soldSerials($l->id, ! empty($data['return_id']) ? (int) $data['return_id'] : null) : [],
                'serials' => $mine[(string) ($ownLineIds[$l->id] ?? 0)] ?? [],
                'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name,
                'unit' => $units[$l->unit_id] ?? '',
                'sold' => Decimal::trim($l->qty),
                'returnable' => Decimal::trim(Decimal::round(bcdiv(bcmul($left, $l->qty, 10), $l->qty_base, 10), 4)),
                'qty' => $own->has($l->id) ? Decimal::trim((string) $own->get($l->id)) : '',
            ];
        })->filter()->values()->all());
    }

    private function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'customer_id' => ['required', TenantRule::exists('customers')],
            'department_id' => ['required', TenantRule::exists('departments')],
            'sale_id' => ['required', TenantRule::exists('sales')],
            'refund_method' => ['required', Rule::in(array_keys(self::REFUND))],
            'bank_id' => ['nullable', 'required_if:refund_method,bank', TenantRule::exists('banks')],
            'memo' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.sale_line_id' => ['required', Rule::exists('sale_lines', 'id')->where('company_id', CurrentCompany::id())],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'lines.*.serials' => ['nullable', 'array', 'max:2000'],
            'lines.*.serials.*' => ['string', 'max:100'],
        ];
    }

    private function form(?array $doc): Response
    {
        return Inertia::render('Sales/Returns/Form', [
            'doc' => $doc,
            'customers' => Customer::query()->orderBy('name')->limit(1000)->get(['id', 'code', 'name']),
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'entities' => SalesMenu::tabs(),
        ]);
    }
}