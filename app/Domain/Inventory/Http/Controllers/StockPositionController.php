<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Domain\Inventory\InventoryMenu;
use App\Domain\Inventory\Models\StockBalance;
use App\Domain\Master\Models\Department;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockPositionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('inventory.stock_position.view');

        $search = trim((string) $request->query('search', ''));
        $departmentId = (int) $request->query('department_id', 0);
        $showZero = $request->boolean('show_zero');

        $rows = StockBalance::query()
            ->join('items', 'items.id', '=', 'stock_balances.item_id')
            ->join('departments', 'departments.id', '=', 'stock_balances.department_id')
            ->join('units', 'units.id', '=', 'items.base_unit_id')
            ->select([
                'stock_balances.item_id', 'stock_balances.department_id', 'stock_balances.qty_base',
                'items.code', 'items.name', 'departments.name as department', 'units.name as unit',
            ])
            ->selectRaw('(SELECT COALESCE(SUM(l.qty_remaining * l.unit_cost), 0) FROM stock_layers l
                WHERE l.company_id = stock_balances.company_id AND l.item_id = stock_balances.item_id
                AND l.department_id = stock_balances.department_id) AS value')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('items.code', 'ilike', "%{$search}%")->orWhere('items.name', 'ilike', "%{$search}%")
            ))
            ->when($departmentId > 0, fn ($q) => $q->where('stock_balances.department_id', $departmentId))
            ->when(! $showZero, fn ($q) => $q->where('stock_balances.qty_base', '>', 0))
            ->orderBy('items.code')->orderBy('departments.code')
            ->paginate(20)->withQueryString()
            ->through(fn ($r) => [
                'item_id' => $r->item_id,
                'department_id' => $r->department_id,
                'code' => $r->code,
                'name' => $r->name,
                'department' => $r->department,
                'unit' => $r->unit,
                'qty' => Decimal::trim($r->qty_base),
                'value' => Decimal::round((string) $r->value, 2),
            ]);

        return Inertia::render('Inventory/StockPosition/Index', [
            'entities' => InventoryMenu::tabs(),
            'rows' => $rows,
            'filters' => [
                'search' => $search,
                'department_id' => $departmentId > 0 ? (string) $departmentId : '',
                'show_zero' => $showZero,
            ],
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }
}