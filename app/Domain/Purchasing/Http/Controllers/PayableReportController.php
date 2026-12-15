<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Supplier;
use App\Domain\Purchasing\Models\Payable;
use App\Domain\Purchasing\Models\PurchaseLine;
use App\Domain\Purchasing\PurchasingMenu;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PayableReportController extends Controller
{
    private const OUTSTANDING = '(payables.amount - payables.paid - payables.returned)';

    public function outstanding(Request $request): Response
    {
        Gate::authorize('purchasing.payable.view');

        $data = $request->validate([
            'view' => ['nullable', Rule::in(['invoices', 'aging'])],
            'supplier_id' => ['nullable', TenantRule::exists('suppliers')],
            'as_of' => ['nullable', 'date'],
            'overdue' => ['nullable', 'boolean'],
        ]);

        $view = $data['view'] ?? 'invoices';
        $asOf = $data['as_of'] ?? now()->toDateString();
        $supplierId = isset($data['supplier_id']) ? (int) $data['supplier_id'] : null;
        $overdue = (bool) ($data['overdue'] ?? false);
        $o = self::OUTSTANDING;

        $base = fn () => Payable::query()
            ->join('suppliers', 'suppliers.id', '=', 'payables.supplier_id')
            ->whereRaw("{$o} > 0")
            ->when($supplierId, fn ($q) => $q->where('payables.supplier_id', $supplierId));

        $rows = null;
        $aging = null;
        $agingTotals = null;

        if ($view === 'invoices') {
            $rows = $base()
                ->leftJoin('purchases', 'purchases.id', '=', 'payables.purchase_id')
                ->leftJoin('opening_payables', 'opening_payables.id', '=', 'payables.opening_payable_id')
                ->when($overdue, fn ($q) => $q->whereDate('payables.due_date', '<', $asOf))
                ->select([
                    'payables.id', 'suppliers.name as supplier',
                    'payables.due_date', 'payables.amount', 'payables.paid', 'payables.returned',
                ])
                ->selectRaw('COALESCE(purchases.number, opening_payables.number) AS number')
                ->selectRaw('COALESCE(purchases.date, opening_payables.date) AS date')
                ->selectRaw("{$o} AS outstanding")
                ->selectRaw('GREATEST(0, ?::date - payables.due_date) AS days_overdue', [$asOf])
                ->orderBy('payables.due_date')->orderBy('payables.id')
                ->paginate(20)->withQueryString()
                ->through(fn ($r) => [
                    'id' => $r->id,
                    'number' => $r->number,
                    'date' => substr((string) $r->date, 0, 10),
                    'supplier' => $r->supplier,
                    'due_date' => $r->due_date->toDateString(),
                    'amount' => $r->amount,
                    'paid' => $r->paid,
                    'returned' => $r->returned,
                    'outstanding' => Decimal::round((string) $r->outstanding, 2),
                    'days_overdue' => (int) $r->days_overdue,
                ]);
        } else {
            $aging = $base()
                ->groupBy('suppliers.id', 'suppliers.name')
                ->select(['suppliers.id', 'suppliers.name'])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE payables.due_date >= ?::date), 0) AS not_due", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - payables.due_date BETWEEN 1 AND 30), 0) AS d30", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - payables.due_date BETWEEN 31 AND 60), 0) AS d60", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - payables.due_date BETWEEN 61 AND 90), 0) AS d90", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - payables.due_date > 90), 0) AS over90", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}), 0) AS total")
                ->orderBy('suppliers.name')->limit(500)->get()
                ->map(fn ($r) => [
                    'supplier_id' => $r->id,
                    'supplier' => $r->name,
                    'not_due' => Decimal::round((string) $r->not_due, 2),
                    'd30' => Decimal::round((string) $r->d30, 2),
                    'd60' => Decimal::round((string) $r->d60, 2),
                    'd90' => Decimal::round((string) $r->d90, 2),
                    'over90' => Decimal::round((string) $r->over90, 2),
                    'total' => Decimal::round((string) $r->total, 2),
                ])->all();

            $agingTotals = array_fill_keys(['not_due', 'd30', 'd60', 'd90', 'over90', 'total'], '0.00');

            foreach ($aging as $a) {
                foreach ($agingTotals as $key => $sum) {
                    $agingTotals[$key] = bcadd($sum, $a[$key], 2);
                }
            }
        }

        return Inertia::render('Purchasing/Reports/Outstanding', [
            'entities' => PurchasingMenu::tabs(),
            'view' => $view,
            'filters' => [
                'supplier_id' => $supplierId ? (string) $supplierId : '',
                'as_of' => $asOf,
                'overdue' => $overdue,
            ],
            'rows' => $rows,
            'aging' => $aging,
            'agingTotals' => $agingTotals,
            'total' => Decimal::round((string) $base()->selectRaw("COALESCE(SUM({$o}), 0) AS total")->first()->total, 2),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function priceHistory(Request $request): Response
    {
        Gate::authorize('purchasing.price_history.view');

        $data = $request->validate([
            'item_id' => ['nullable', TenantRule::exists('items', 'id', ['type' => 'goods'])],
            'supplier_id' => ['nullable', TenantRule::exists('suppliers')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $item = isset($data['item_id']) ? Item::query()->find($data['item_id']) : null;
        $supplierId = isset($data['supplier_id']) ? (int) $data['supplier_id'] : null;
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;

        $rows = null;
        $summary = null;

        if ($item) {
            $base = fn () => PurchaseLine::query()
                ->join('purchases', 'purchases.id', '=', 'purchase_lines.purchase_id')
                ->whereNull('purchases.deleted_at')
                ->where('purchase_lines.item_id', $item->id)
                ->when($supplierId, fn ($q) => $q->where('purchases.supplier_id', $supplierId))
                ->when($from, fn ($q) => $q->where('purchases.date', '>=', $from))
                ->when($to, fn ($q) => $q->where('purchases.date', '<=', $to));

            $rows = $base()
                ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
                ->join('units', 'units.id', '=', 'purchase_lines.unit_id')
                ->select([
                    'purchase_lines.id', 'purchases.number', 'purchases.date', 'suppliers.name as supplier', 'units.name as unit',
                    'purchase_lines.qty', 'purchase_lines.price', 'purchase_lines.disc1', 'purchase_lines.disc2',
                    'purchase_lines.disc3', 'purchase_lines.unit_cost',
                ])
                ->orderByDesc('purchases.date')->orderByDesc('purchase_lines.id')
                ->paginate(20)->withQueryString()
                ->through(fn ($r) => [
                    'id' => $r->id,
                    'number' => $r->number,
                    'date' => substr((string) $r->date, 0, 10),
                    'supplier' => $r->supplier,
                    'unit' => $r->unit,
                    'qty' => Decimal::trim($r->qty),
                    'price' => Decimal::trim($r->price),
                    'discount' => collect([$r->disc1, $r->disc2, $r->disc3])->map(fn ($d) => Decimal::trim($d))->filter(fn ($d) => $d !== '0' && $d !== '')->implode('+'),
                    'unit_cost' => Decimal::trim($r->unit_cost),
                ]);

            $agg = $base()->selectRaw('COUNT(*) AS n, MIN(purchase_lines.unit_cost) AS min_cost, MAX(purchase_lines.unit_cost) AS max_cost')->first();

            $summary = [
                'count' => (int) $agg->n,
                'min' => $agg->n ? Decimal::trim(Decimal::round((string) $agg->min_cost, 4)) : '',
                'max' => $agg->n ? Decimal::trim(Decimal::round((string) $agg->max_cost, 4)) : '',
                'latest' => Decimal::trim((string) $base()->orderByDesc('purchases.date')->orderByDesc('purchase_lines.id')->value('purchase_lines.unit_cost')),
            ];
        }

        return Inertia::render('Purchasing/Reports/PriceHistory', [
            'entities' => PurchasingMenu::tabs(),
            'filters' => [
                'item_id' => $item ? (string) $item->id : '',
                'supplier_id' => $supplierId ? (string) $supplierId : '',
                'from' => $from ?? '',
                'to' => $to ?? '',
            ],
            'item' => $item ? ['id' => $item->id, 'label' => "{$item->code} - {$item->name}"] : null,
            'rows' => $rows,
            'summary' => $summary,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }
}