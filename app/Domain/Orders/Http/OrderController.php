<?php

namespace App\Domain\Orders\Http;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Domain\Master\Models\Supplier;
use App\Domain\Orders\Actions\SaveOrder;
use App\Domain\Purchasing\PurchasingMenu;
use App\Domain\Sales\SalesMenu;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Pesanan jual ({kind}=sale) dan pesanan beli ({kind}=purchase) beserta DP (BR-09). */
class OrderController extends Controller
{
    public function __construct(private SaveOrder $action) {}

    public function index(Request $request, string $kind): Response
    {
        $cfg = $this->cfg($kind);
        Gate::authorize("{$cfg['module']}.{$cfg['form']}.view");

        $search = trim((string) $request->query('search', ''));
        $model = SaveOrder::config($kind)['model'];

        $rows = $model::query()->with(['party', 'department'])->withSum('deposits', 'amount')
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')->paginate(15)->withQueryString()
            ->through(fn ($o) => [
                'id' => $o->id, 'number' => $o->number, 'date' => $o->date->toDateString(), 'party' => $o->party?->name,
                'total' => $o->total, 'deposit' => Decimal::round((string) ($o->deposits_sum_amount ?? 0), 2), 'status' => $o->status,
            ]);

        return Inertia::render('Orders/Index', [
            'kind' => $kind, 'title' => $cfg['title'], 'partyLabel' => $cfg['party_label'], 'active' => 'orders',
            'entities' => $cfg['menu'](), 'rows' => $rows, 'filters' => ['search' => $search],
            'invoiceUrl' => $cfg['invoice_url'],
            'can' => [
                'create' => Gate::allows("{$cfg['module']}.{$cfg['form']}.create"),
                'update' => Gate::allows("{$cfg['module']}.{$cfg['form']}.update"),
                'delete' => Gate::allows("{$cfg['module']}.{$cfg['form']}.delete"),
                'invoice' => Gate::allows("{$cfg['module']}.{$cfg['invoice_form']}.create"),
            ],
        ]);
    }

    public function create(string $kind): Response
    {
        $cfg = $this->cfg($kind);
        Gate::authorize("{$cfg['module']}.{$cfg['form']}.create");

        return $this->form($kind, null);
    }

    public function edit(int $id, string $kind): Response
    {
        $cfg = $this->cfg($kind);
        Gate::authorize("{$cfg['module']}.{$cfg['form']}.update");

        $o = SaveOrder::config($kind)['model']::query()->with(['lines', 'deposits'])->findOrFail($id);
        abort_if($o->status !== 'open', 403, 'Pesanan sudah menjadi faktur.');

        $itemIds = $o->lines->pluck('item_id')->unique()->all();
        $items = Item::query()->whereIn('id', $itemIds)->get(['id', 'code', 'name'])->keyBy('id');
        $units = ItemUnit::query()->whereIn('item_id', $itemIds)->with('unit:id,name')->get()->groupBy('item_id');
        $fk = SaveOrder::config($kind)['fk'];

        return $this->form($kind, [
            'id' => $o->id, 'number' => $o->number, 'date' => $o->date->toDateString(), 'party_id' => (string) $o->{$fk},
            'department_id' => (string) $o->department_id, 'discount' => Decimal::trim($o->discount), 'memo' => $o->memo ?? '',
            'lines' => $o->lines->map(fn ($l) => [
                'item_id' => (string) $l->item_id, 'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name, 'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim($l->qty), 'price' => Decimal::trim($l->price), 'disc1' => Decimal::trim($l->disc1), 'disc2' => Decimal::trim($l->disc2),
                'disc3' => Decimal::trim($l->disc3), 'line_discount' => Decimal::trim($l->line_discount),
                'units' => $units->get($l->item_id, collect())->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all(),
            ])->values()->all(),
            'deposits' => $o->deposits->map(fn ($d) => ['date' => $d->date->toDateString(), 'method' => $d->method, 'bank_id' => (string) ($d->bank_id ?? ''), 'amount' => Decimal::trim($d->amount)])->values()->all(),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $cfg = $this->cfg($kind);
        Gate::authorize("{$cfg['module']}.{$cfg['form']}.create");

        $this->action->handle($kind, $request->validate($this->rules($cfg)));

        return redirect()->route("{$cfg['module']}.orders.index")->with('success', $cfg['title'].' disimpan.');
    }

    public function update(Request $request, int $id, string $kind): RedirectResponse
    {
        $cfg = $this->cfg($kind);
        Gate::authorize("{$cfg['module']}.{$cfg['form']}.update");

        $this->action->handle($kind, $request->validate($this->rules($cfg)), SaveOrder::config($kind)['model']::query()->findOrFail($id));

        return redirect()->route("{$cfg['module']}.orders.index")->with('success', $cfg['title'].' diperbarui.');
    }

    public function destroy(int $id, string $kind): RedirectResponse
    {
        $cfg = $this->cfg($kind);
        Gate::authorize("{$cfg['module']}.{$cfg['form']}.delete");

        $this->action->cancel($kind, SaveOrder::config($kind)['model']::query()->findOrFail($id));

        return back()->with('success', $cfg['title'].' dibatalkan; DP dikembalikan (jurnal dibalik).');
    }

    private function cfg(string $kind): array
    {
        return match ($kind) {
            'sale' => ['module' => 'sales', 'form' => 'sale_order', 'invoice_form' => 'sale', 'title' => 'Pesanan Jual', 'party_label' => 'Pelanggan',
                'menu' => fn () => SalesMenu::tabs(), 'invoice_url' => route('sales.documents.create')],
            'purchase' => ['module' => 'purchasing', 'form' => 'purchase_order', 'invoice_form' => 'purchase', 'title' => 'Pesanan Beli', 'party_label' => 'Supplier',
                'menu' => fn () => PurchasingMenu::tabs(), 'invoice_url' => route('purchasing.documents.create', 'purchases')],
            default => abort(404),
        };
    }

    private function rules(array $cfg): array
    {
        return [
            'date' => ['required', 'date'],
            'party_id' => ['required', TenantRule::exists($cfg['party_label'] === 'Pelanggan' ? 'customers' : 'suppliers')],
            'department_id' => ['required', TenantRule::exists('departments')],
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
            'deposits' => ['nullable', 'array', 'max:20'],
            'deposits.*.date' => ['nullable', 'date'],
            'deposits.*.method' => ['required', 'in:cash,debit,credit_card'],
            'deposits.*.bank_id' => ['nullable', TenantRule::exists('banks')],
            'deposits.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }

    private function form(string $kind, ?array $doc): Response
    {
        $cfg = $this->cfg($kind);
        $parties = $kind === 'sale'
            ? Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'code', 'name'])
            : Supplier::query()->orderBy('name')->limit(1000)->get(['id', 'code', 'name']);

        return Inertia::render('Orders/Form', [
            'kind' => $kind, 'title' => $cfg['title'], 'partyLabel' => $cfg['party_label'], 'active' => 'orders', 'module' => $cfg['module'],
            'doc' => $doc, 'parties' => $parties,
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'methods' => array_values(array_filter(PaymentMethods::options(), fn ($m) => $m['value'] !== 'credit')),
            'entities' => $cfg['menu'](),
        ]);
    }
}
