<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Domain\Inventory\Actions\CancelStockDocument;
use App\Domain\Inventory\Actions\SaveStockAdjustment;
use App\Domain\Inventory\Actions\SaveStockOpname;
use App\Domain\Inventory\Actions\SaveStockTransfer;
use App\Domain\Inventory\InventoryMenu;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Inventory\Models\StockOpname;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\StockDocuments;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemUnit;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockDocumentController extends Controller
{
    public function __construct(
        private SaveStockAdjustment $adjustment,
        private SaveStockOpname $opname,
        private SaveStockTransfer $transfer,
        private CancelStockDocument $cancel,
    ) {}

    public function index(Request $request, string $kind): Response
    {
        $cfg = StockDocuments::config($kind);
        Gate::authorize("inventory.{$cfg['form']}.view");

        $search = trim((string) $request->query('search', ''));

        $rows = $this->model($kind)::query()
            ->with($kind === 'transfer' ? ['fromDepartment', 'toDepartment'] : ['department'])
            ->withCount('lines')->withSum('lines', 'value')
            ->when($kind === 'adjustment-in', fn ($q) => $q->where('type', 'in'))
            ->when($kind === 'adjustment-out', fn ($q) => $q->where('type', 'out'))
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (Model $d) => [
                'id' => $d->id,
                'number' => $d->number,
                'date' => $d->date->toDateString(),
                'department' => $kind === 'transfer'
                    ? ($d->fromDepartment?->name.' → '.$d->toDepartment?->name)
                    : $d->department?->name,
                'memo' => $d->memo,
                'lines' => $d->lines_count,
                'value' => Decimal::round((string) ($d->lines_sum_value ?? 0), 2),
            ]);

        return Inertia::render('Inventory/Documents/Index', [
            'kind' => $kind,
            'label' => $cfg['label'],
            'entities' => InventoryMenu::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'can' => [
                'create' => Gate::allows("inventory.{$cfg['form']}.create"),
                'update' => Gate::allows("inventory.{$cfg['form']}.update"),
                'delete' => Gate::allows("inventory.{$cfg['form']}.delete"),
            ],
        ]);
    }

    public function create(string $kind): Response
    {
        $cfg = StockDocuments::config($kind);
        Gate::authorize("inventory.{$cfg['form']}.create");

        return $this->form($kind, $cfg['label'], null);
    }

    public function edit(string $kind, int $id): Response
    {
        $cfg = StockDocuments::config($kind);
        Gate::authorize("inventory.{$cfg['form']}.update");

        $doc = $this->model($kind)::query()->findOrFail($id);

        return $this->form($kind, $cfg['label'], $this->formData($kind, $doc));
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $cfg = StockDocuments::config($kind);
        Gate::authorize("inventory.{$cfg['form']}.create");

        $this->save($kind, $request->validate($this->rules($kind)), null);

        return redirect()->route('inventory.documents.index', $kind)->with('success', $cfg['label'].' disimpan.');
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        $cfg = StockDocuments::config($kind);
        Gate::authorize("inventory.{$cfg['form']}.update");

        $doc = $this->model($kind)::query()->findOrFail($id);
        $this->save($kind, $request->validate($this->rules($kind)), $doc);

        return redirect()->route('inventory.documents.index', $kind)->with('success', $cfg['label'].' diperbarui.');
    }

    public function destroy(string $kind, int $id): RedirectResponse
    {
        $cfg = StockDocuments::config($kind);
        Gate::authorize("inventory.{$cfg['form']}.delete");

        $this->cancel->handle($this->model($kind)::query()->findOrFail($id), $cfg['source']);

        return back()->with('success', $cfg['label'].' dibatalkan.');
    }

    /** Opname: memuat semua barang yang punya stok di gudang, jumlah fisik awal = stok sistem. */
    public function opnameLoad(Request $request): JsonResponse
    {
        Gate::authorize('inventory.opname.create');

        $data = $request->validate(['department_id' => ['required', TenantRule::exists('departments')]]);

        $balances = StockBalance::query()
            ->join('items', 'items.id', '=', 'stock_balances.item_id')
            ->where('stock_balances.department_id', $data['department_id'])
            ->where('stock_balances.qty_base', '>', 0)
            ->whereNull('items.deleted_at')
            ->orderBy('items.code')->limit(500)
            ->get(['stock_balances.item_id', 'stock_balances.qty_base', 'items.code', 'items.name', 'items.base_unit_id']);

        $units = ItemUnit::query()->whereIn('item_id', $balances->pluck('item_id'))->with('unit:id,name')->get()->groupBy('item_id');

        return response()->json($balances->map(fn ($b) => [
            'item_id' => (string) $b->item_id,
            'label' => "{$b->code} - {$b->name}",
            'unit_id' => (string) $b->base_unit_id,
            'qty' => Decimal::trim($b->qty_base),
            'unit_cost' => '',
            'units' => ($units[$b->item_id] ?? collect())->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all(),
        ])->all());
    }

    private function model(string $kind): string
    {
        return match ($kind) {
            'adjustment-in', 'adjustment-out' => StockAdjustment::class,
            'opname' => StockOpname::class,
            'transfer' => StockTransfer::class,
        };
    }

    private function save(string $kind, array $data, ?Model $doc): Model
    {
        return match ($kind) {
            'adjustment-in' => $this->adjustment->handle('in', $data, $doc),
            'adjustment-out' => $this->adjustment->handle('out', $data, $doc),
            'opname' => $this->opname->handle($data, $doc),
            'transfer' => $this->transfer->handle($data, $doc),
        };
    }

    private function rules(string $kind): array
    {
        $rules = [
            'date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.item_id' => ['required', TenantRule::exists('items', 'id', ['type' => 'goods'])],
            'lines.*.unit_id' => ['required', TenantRule::exists('units')],
            'lines.*.qty' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ];

        if ($kind === 'transfer') {
            $rules['from_department_id'] = ['required', TenantRule::exists('departments')];
            $rules['to_department_id'] = ['required', TenantRule::exists('departments'), 'different:from_department_id'];
        } else {
            $rules['department_id'] = ['required', TenantRule::exists('departments')];
        }

        if ($kind === 'adjustment-in') {
            $rules['lines.*.unit_cost'] = ['required', 'numeric', 'min:0', 'max:9999999999999'];
        }

        return $rules;
    }

    private function form(string $kind, string $label, ?array $doc): Response
    {
        return Inertia::render('Inventory/Documents/Form', [
            'kind' => $kind,
            'label' => $label,
            'doc' => $doc,
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'entities' => InventoryMenu::tabs(),
        ]);
    }

    private function formData(string $kind, Model $doc): array
    {
        $doc->load('lines');

        $itemIds = $doc->lines->pluck('item_id')->unique()->all();
        $items = Item::query()->whereIn('id', $itemIds)->get(['id', 'code', 'name'])->keyBy('id');
        $units = ItemUnit::query()->whereIn('item_id', $itemIds)->with('unit:id,name')->get()->groupBy('item_id');

        $lines = $doc->lines->map(function ($l) use ($kind, $items, $units) {
            $itemUnits = $units->get($l->item_id, collect());
            $conversion = $itemUnits->firstWhere('unit_id', $l->unit_id)?->conversion ?? '1';

            return [
                'item_id' => (string) $l->item_id,
                'label' => $items[$l->item_id]->code.' - '.$items[$l->item_id]->name,
                'unit_id' => (string) $l->unit_id,
                'qty' => Decimal::trim($kind === 'opname' ? $l->qty_input : $l->qty),
                'unit_cost' => $kind === 'adjustment-in' ? Decimal::trim(Decimal::mul($l->unit_cost, $conversion, 4)) : '',
                'units' => $itemUnits->map(fn ($u) => ['unit_id' => $u->unit_id, 'name' => $u->unit->name])->values()->all(),
            ];
        })->values()->all();

        $first = (string) ($doc->department_id ?? $doc->from_department_id);

        return [
            'id' => $doc->id,
            'number' => $doc->number,
            'date' => $doc->date->toDateString(),
            'department_id' => $first,
            'from_department_id' => (string) ($doc->from_department_id ?? $first),
            'to_department_id' => (string) ($doc->to_department_id ?? $first),
            'memo' => $doc->memo ?? '',
            'lines' => $lines,
        ];
    }
}