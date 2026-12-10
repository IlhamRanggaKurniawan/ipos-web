<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Domain\Inventory\InventoryMenu;
use App\Domain\Inventory\Reports\StockCardQuery;
use App\Domain\Inventory\Reports\StockMinimumQuery;
use App\Domain\Inventory\Reports\StockMutationQuery;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockReportController extends Controller
{
    public function card(Request $request, StockCardQuery $query): Response
    {
        Gate::authorize('master.stock_card.view');

        $data = $request->validate([
            'item_id' => ['nullable', TenantRule::exists('items', 'id', ['type' => 'goods'])],
            'department_id' => ['nullable', TenantRule::exists('departments')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        $departmentId = isset($data['department_id']) ? (int) $data['department_id'] : null;

        $item = isset($data['item_id']) ? Item::query()->with('baseUnit:id,name')->find($data['item_id']) : null;

        return Inertia::render('Inventory/Reports/StockCard', [
            'entities' => InventoryMenu::tabs(),
            'filters' => [
                'item_id' => $item ? (string) $item->id : '',
                'department_id' => $departmentId ? (string) $departmentId : '',
                'from' => $from,
                'to' => $to,
            ],
            'item' => $item ? ['id' => $item->id, 'label' => "{$item->code} - {$item->name}", 'unit' => $item->baseUnit?->name] : null,
            'result' => $item ? $query->handle($item->id, $departmentId, $from, $to) : null,
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function minimum(Request $request, StockMinimumQuery $query): Response
    {
        Gate::authorize('inventory.stock_minimum.view');

        $mode = $request->query('mode') === 'department' ? 'department' : 'total';
        $departmentId = (int) $request->query('department_id') ?: null;
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('Inventory/Reports/StockMinimum', [
            'entities' => InventoryMenu::tabs(),
            'rows' => $query->handle($mode, $departmentId, $search),
            'filters' => [
                'mode' => $mode,
                'department_id' => $departmentId ? (string) $departmentId : '',
                'search' => $search,
            ],
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function mutation(Request $request, StockMutationQuery $query): Response
    {
        Gate::authorize('inventory.stock_mutation.view');

        $data = $request->validate([
            'department_id' => ['nullable', TenantRule::exists('departments')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        $departmentId = isset($data['department_id']) ? (int) $data['department_id'] : null;
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('Inventory/Reports/StockMutation', [
            'entities' => InventoryMenu::tabs(),
            'rows' => $query->handle($from, $to, $departmentId, $search),
            'filters' => [
                'department_id' => $departmentId ? (string) $departmentId : '',
                'from' => $from,
                'to' => $to,
                'search' => $search,
            ],
            'departments' => Department::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }
}