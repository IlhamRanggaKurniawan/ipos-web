<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Master\Actions\ResolveSellPrice;
use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Sales\Actions\PostSale;
use App\Domain\Sales\Models\Sale;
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

    public function create(): Response
    {
        Gate::authorize('sales.sale.create');

        return $this->form(null);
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
        abort_unless(Gate::any(['sales.sale.create', 'sales.sale.update', 'sales.pos.create']), 403);

        $data = $request->validate([
            'item_id' => ['required', TenantRule::exists('items')],
            'unit_id' => ['required', TenantRule::exists('units')],
            'qty' => ['required', 'numeric', 'gt:0'],
            'customer_id' => ['nullable', TenantRule::exists('customers')],
        ]);

        $item = Item::query()->findOrFail($data['item_id']);
        $groupId = ! empty($data['customer_id']) ? Customer::query()->whereKey($data['customer_id'])->value('group_id') : null;
        $level = (int) ($groupId ? CustomerGroup::query()->whereKey($groupId)->value('level') : 1) ?: 1;

        $price = app(ResolveSellPrice::class)->handle($item, (int) $data['unit_id'], (string) $data['qty'], $level);

        return response()->json([
            'price' => Decimal::trim($price),
            'disc1' => Decimal::trim($item->disc1),
            'disc2' => Decimal::trim($item->disc2),
            'disc3' => Decimal::trim($item->disc3),
        ]);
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
            'lines.*.item_id' => ['required', TenantRule::exists('items')],
            'lines.*.unit_id' => ['required', TenantRule::exists('units')],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.disc1' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.disc2' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.disc3' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.line_discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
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
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'code', 'name']),
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMethods::options(),
            'defaultCustomerId' => GeneralSettings::defaultCustomerId(),
            'defaultDueDays' => GeneralSettings::defaultDueDays(),
            'entities' => SalesMenu::tabs(),
        ]);
    }

    private function formData(Sale $s): array
    {
        $s->load(['lines', 'payments']);

        $itemIds = $s->lines->pluck('item_id')->unique()->all();
        $items = Item::query()->whereIn('id', $itemIds)->get(['id', 'code', 'name'])->keyBy('id');
        $units = ItemUnit::query()->whereIn('item_id', $itemIds)->with('unit:id,name')->get()->groupBy('item_id');

        return [
            'id' => $s->id,
            'number' => $s->number,
            'date' => $s->date->toDateString(),
            'customer_id' => (string) $s->customer_id,
            'department_id' => (string) $s->department_id,
            'due_days' => $s->due_date ? (string) (int) abs(round($s->date->diffInDays($s->due_date))) : '',
            'discount' => Decimal::trim($s->discount),
            'memo' => $s->memo ?? '',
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