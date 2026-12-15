<?php

namespace App\Domain\Reports;

use App\Domain\Reports\Definitions\Kit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/** Data grafik dashboard. Tiap blok hanya diisi bila pengguna berhak atas laporan sumbernya; query menyaring company_id lewat Kit. */
final class DashboardData
{
    public function build(): array
    {
        $to = CarbonImmutable::today();
        $from = $to->subDays(29);
        $out = ['range' => [$from->toDateString(), $to->toDateString()], 'trend' => null, 'top_items' => null, 'debts' => null, 'low_stock' => null];

        $canSales = Gate::allows(ReportRegistry::permission('sales'));
        $canBuy = Gate::allows(ReportRegistry::permission('purchases'));

        if ($canSales || $canBuy) {
            $days = [];

            for ($d = $from; $d <= $to; $d = $d->addDay()) {
                $days[$d->toDateString()] = ['date' => $d->toDateString(), 'sales' => 0.0, 'purchases' => 0.0];
            }

            $fill = function (string $table, string $key) use (&$days, $from, $to) {
                foreach (Kit::table($table)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->groupBy('date')->selectRaw('date, SUM(total) AS t')->get() as $r) {
                    $days[Kit::date($r->date)][$key] = (float) $r->t;
                }
            };

            if ($canSales) {
                $fill('sales', 'sales');
            }

            if ($canBuy) {
                $fill('purchases', 'purchases');
            }

            $out['trend'] = ['days' => array_values($days), 'sales' => $canSales, 'purchases' => $canBuy];
        }

        if (Gate::allows(ReportRegistry::permission('sales-by-item'))) {
            $out['top_items'] = Kit::table('sale_lines', 'l', false)
                ->join('sales as s', 's.id', '=', 'l.sale_id')->join('items as i', 'i.id', '=', 'l.item_id')
                ->whereNull('s.deleted_at')->whereBetween('s.date', [$from->toDateString(), $to->toDateString()])
                ->groupBy('i.id', 'i.name')->orderByRaw('SUM(l.total) DESC')->limit(5)
                ->selectRaw('i.name AS label, SUM(l.total) AS value')->get()
                ->map(fn ($r) => ['label' => $r->label, 'value' => (float) $r->value])->all();
        }

        $debts = [];

        foreach (['receivables' => 'Piutang beredar', 'payables' => 'Hutang beredar'] as $table => $label) {
            if (Gate::allows(ReportRegistry::permission($table))) {
                $debts[] = ['label' => $label, 'value' => (float) Kit::table($table, null, false)->selectRaw('COALESCE(SUM(amount - paid - returned), 0) AS v')->value('v')];
            }
        }

        $out['debts'] = $debts ?: null;

        if (Gate::allows(ReportRegistry::permission('stock-minimum'))) {
            $out['low_stock'] = (int) Kit::table('items', 'i')->where('i.type', 'goods')->where('i.min_stock', '>', 0)
                ->whereRaw('COALESCE((SELECT SUM(b.qty_base) FROM stock_balances b WHERE b.item_id = i.id AND b.company_id = i.company_id), 0) < i.min_stock')->count();
        }

        return $out;
    }
}
