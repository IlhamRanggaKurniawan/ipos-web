<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Domain\Inventory\Actions\DeleteOpeningStock;
use App\Domain\Inventory\Actions\SaveOpeningStock;
use App\Domain\Inventory\InventoryMenu;
use App\Domain\Inventory\Models\OpeningStock;
use App\Domain\Master\Models\Department;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OpeningStockController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('inventory.opening_stock.view');

        $search = trim((string) $request->query('search', ''));

        $rows = OpeningStock::query()
            ->with(['item.baseUnit:id,name', 'department:id,code,name'])
            ->when($search !== '', fn ($q) => $q->whereHas('item', fn ($i) => $i->where(
                fn ($g) => $g->where('code', 'ilike', "%{$search}%")->orWhere('name', 'ilike', "%{$search}%")
            )))
            ->orderByDesc('as_of')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (OpeningStock $o) => [
                'id' => $o->id,
                'item_id' => $o->item_id,
                'item_code' => $o->item->code,
                'item_name' => $o->item->name,
                'unit' => $o->item->baseUnit?->name,
                'department_id' => $o->department_id,
                'department' => $o->department?->name,
                'qty' => Decimal::trim($o->qty),
                'unit_cost' => Decimal::trim($o->unit_cost),
                'value' => Decimal::mul($o->qty, $o->unit_cost, 2),
                'as_of' => $o->as_of->toDateString(),
            ]);

        return Inertia::render('Inventory/OpeningStocks/Index', [
            'entities' => InventoryMenu::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
            'can' => [
                'create' => Gate::allows('inventory.opening_stock.create'),
                'update' => Gate::allows('inventory.opening_stock.update'),
                'delete' => Gate::allows('inventory.opening_stock.delete'),
            ],
        ]);
    }

    public function store(Request $request, SaveOpeningStock $action): RedirectResponse
    {
        Gate::authorize('inventory.opening_stock.create');

        $action->handle($request->validate($this->rules()));

        return back()->with('success', 'Saldo awal stok disimpan.');
    }

    public function update(Request $request, int $id, SaveOpeningStock $action): RedirectResponse
    {
        Gate::authorize('inventory.opening_stock.update');

        $action->handle($request->validate($this->rules()), OpeningStock::query()->findOrFail($id));

        return back()->with('success', 'Saldo awal stok diperbarui.');
    }

    public function destroy(int $id, DeleteOpeningStock $action): RedirectResponse
    {
        Gate::authorize('inventory.opening_stock.delete');

        $action->handle(OpeningStock::query()->findOrFail($id));

        return back()->with('success', 'Saldo awal stok dihapus.');
    }

    private function rules(): array
    {
        return [
            'item_id' => ['required', TenantRule::exists('items', 'id', ['type' => 'goods'])],
            'department_id' => ['required', TenantRule::exists('departments')],
            'qty' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'as_of' => ['required', 'date'],
        ];
    }
}