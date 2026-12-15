<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\Item;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Sales\Models\SaleLine;
use App\Domain\Sales\SalesMenu;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReceivableReportController extends Controller
{
    private const OUTSTANDING = '(receivables.amount - receivables.paid - receivables.returned)';

    public function outstanding(Request $request): Response
    {
        Gate::authorize('sales.receivable.view');

        $data = $request->validate([
            'view' => ['nullable', Rule::in(['invoices', 'aging'])],
            'customer_id' => ['nullable', TenantRule::exists('customers')],
            'as_of' => ['nullable', 'date'],
            'overdue' => ['nullable', 'boolean'],
        ]);

        $view = $data['view'] ?? 'invoices';
        $asOf = $data['as_of'] ?? now()->toDateString();
        $customerId = isset($data['customer_id']) ? (int) $data['customer_id'] : null;
        $overdue = (bool) ($data['overdue'] ?? false);
        $o = self::OUTSTANDING;

        $base = fn () => Receivable::query()
            ->join('customers', 'customers.id', '=', 'receivables.customer_id')
            ->whereRaw("{$o} > 0")
            ->when($customerId, fn ($q) => $q->where('receivables.customer_id', $customerId));

        $rows = null;
        $aging = null;
        $agingTotals = null;

        if ($view === 'invoices') {
            $rows = $base()
                ->leftJoin('sales', 'sales.id', '=', 'receivables.sale_id')
                ->leftJoin('opening_receivables', 'opening_receivables.id', '=', 'receivables.opening_receivable_id')
                ->when($overdue, fn ($q) => $q->whereDate('receivables.due_date', '<', $asOf))
                ->select([
                    'receivables.id', 'customers.name as customer',
                    'receivables.due_date', 'receivables.amount', 'receivables.paid', 'receivables.returned',
                ])
                ->selectRaw('COALESCE(sales.number, opening_receivables.number) AS number')
                ->selectRaw('COALESCE(sales.date, opening_receivables.date) AS date')
                ->selectRaw("{$o} AS outstanding")
                ->selectRaw('GREATEST(0, ?::date - receivables.due_date) AS days_overdue', [$asOf])
                ->orderBy('receivables.due_date')->orderBy('receivables.id')
                ->paginate(20)->withQueryString()
                ->through(fn ($r) => [
                    'id' => $r->id,
                    'number' => $r->number,
                    'date' => substr((string) $r->date, 0, 10),
                    'customer' => $r->customer,
                    'due_date' => $r->due_date->toDateString(),
                    'amount' => $r->amount,
                    'paid' => $r->paid,
                    'returned' => $r->returned,
                    'outstanding' => Decimal::round((string) $r->outstanding, 2),
                    'days_overdue' => (int) $r->days_overdue,
                ]);
        } else {
            $aging = $base()
                ->groupBy('customers.id', 'customers.name')
                ->select(['customers.id', 'customers.name'])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE receivables.due_date >= ?::date), 0) AS not_due", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - receivables.due_date BETWEEN 1 AND 30), 0) AS d30", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - receivables.due_date BETWEEN 31 AND 60), 0) AS d60", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - receivables.due_date BETWEEN 61 AND 90), 0) AS d90", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - receivables.due_date > 90), 0) AS over90", [$asOf])
                ->selectRaw("COALESCE(SUM({$o}), 0) AS total")
                ->orderBy('customers.name')->limit(500)->get()
                ->map(fn ($r) => [
                    'customer_id' => $r->id,
                    'customer' => $r->name,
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

        return Inertia::render('Sales/Reports/Outstanding', [
            'entities' => SalesMenu::tabs(),
            'view' => $view,
            'filters' => [
                'customer_id' => $customerId ? (string) $customerId : '',
                'as_of' => $asOf,
                'overdue' => $overdue,
            ],
            'rows' => $rows,
            'aging' => $aging,
            'agingTotals' => $agingTotals,
            'total' => Decimal::round((string) $base()->selectRaw("COALESCE(SUM({$o}), 0) AS total")->first()->total, 2),
            'customers' => Customer::query()->orderBy('name')->limit(1000)->get(['id', 'code', 'name']),
        ]);
    }

    public function priceHistory(Request $request): Response
    {
        Gate::authorize('sales.price_history.view');

        $data = $request->validate([
            'item_id' => ['nullable', TenantRule::exists('items')],
            'customer_id' => ['nullable', TenantRule::exists('customers')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $item = isset($data['item_id']) ? Item::query()->find($data['item_id']) : null;
        $customerId = isset($data['customer_id']) ? (int) $data['customer_id'] : null;
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;

        $rows = null;
        $summary = null;

        if ($item) {
            $effective = '(sale_lines.total / sale_lines.qty_base)'; // harga efektif per satuan dasar setelah semua diskon

            $base = fn () => SaleLine::query()
                ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
                ->whereNull('sales.deleted_at')
                ->where('sale_lines.item_id', $item->id)
                ->when($customerId, fn ($q) => $q->where('sales.customer_id', $customerId))
                ->when($from, fn ($q) => $q->where('sales.date', '>=', $from))
                ->when($to, fn ($q) => $q->where('sales.date', '<=', $to));

            $rows = $base()
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->join('units', 'units.id', '=', 'sale_lines.unit_id')
                ->select([
                    'sale_lines.id', 'sales.number', 'sales.date', 'customers.name as customer', 'units.name as unit',
                    'sale_lines.qty', 'sale_lines.price', 'sale_lines.disc1', 'sale_lines.disc2', 'sale_lines.disc3',
                ])
                ->selectRaw("{$effective} AS effective")
                ->orderByDesc('sales.date')->orderByDesc('sale_lines.id')
                ->paginate(20)->withQueryString()
                ->through(fn ($r) => [
                    'id' => $r->id,
                    'number' => $r->number,
                    'date' => substr((string) $r->date, 0, 10),
                    'customer' => $r->customer,
                    'unit' => $r->unit,
                    'qty' => Decimal::trim($r->qty),
                    'price' => Decimal::trim($r->price),
                    'discount' => collect([$r->disc1, $r->disc2, $r->disc3])->map(fn ($d) => Decimal::trim($d))->filter(fn ($d) => $d !== '0' && $d !== '')->implode('+'),
                    'effective' => Decimal::trim(Decimal::round((string) $r->effective, 4)),
                ]);

            $agg = $base()->selectRaw("COUNT(*) AS n, MIN({$effective}) AS min_price, MAX({$effective}) AS max_price")->first();
            $latest = $base()->selectRaw("{$effective} AS effective")->orderByDesc('sales.date')->orderByDesc('sale_lines.id')->first();

            $summary = [
                'count' => (int) $agg->n,
                'min' => $agg->n ? Decimal::trim(Decimal::round((string) $agg->min_price, 4)) : '',
                'max' => $agg->n ? Decimal::trim(Decimal::round((string) $agg->max_price, 4)) : '',
                'latest' => $latest ? Decimal::trim(Decimal::round((string) $latest->effective, 4)) : '',
            ];
        }

        return Inertia::render('Sales/Reports/PriceHistory', [
            'entities' => SalesMenu::tabs(),
            'filters' => [
                'item_id' => $item ? (string) $item->id : '',
                'customer_id' => $customerId ? (string) $customerId : '',
                'from' => $from ?? '',
                'to' => $to ?? '',
            ],
            'item' => $item ? ['id' => $item->id, 'label' => "{$item->code} - {$item->name}"] : null,
            'rows' => $rows,
            'summary' => $summary,
            'customers' => Customer::query()->orderBy('name')->limit(1000)->get(['id', 'code', 'name']),
        ]);
    }
}