<?php

namespace App\Domain\Reports\Definitions;

use App\Domain\Reports\ReportResult;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/** Laporan tahap P2: komisi sales, poin, kartu, analisa laba, per supplier, neraca lajur. */
final class ExtraReports
{
    private const PL = ['revenue', 'cogs', 'expense'];

    public static function definitions(): array
    {
        $range = [Kit::from(), Kit::to()];

        return [
            'sales-commission' => ['title' => 'Komisi Sales', 'group' => 'Penjualan', 'filters' => [...$range, Kit::select('salesperson_id', 'Sales', 'salespersons')], 'run' => fn (array $f) => self::commission($f)],
            'card-payments' => ['title' => 'Pembayaran Kartu', 'group' => 'Penjualan', 'filters' => [...$range, Kit::select('bank_id', 'Bank', 'banks')], 'run' => fn (array $f) => self::cards($f)],
            'sales-by-supplier' => ['title' => 'Penjualan per Supplier', 'group' => 'Penjualan', 'filters' => [...$range, Kit::select('supplier_id', 'Supplier', 'suppliers')], 'run' => fn (array $f) => self::bySupplier($f)],
            'customer-points' => ['title' => 'Saldo Poin Pelanggan', 'group' => 'Master', 'filters' => [...$range, Kit::text()], 'run' => fn (array $f) => self::points($f)],
            'profit-by-item' => ['title' => 'Analisa Laba per Item', 'group' => 'Keuangan', 'filters' => [...$range, Kit::select('department_id', 'Departemen', 'departments'), Kit::text()], 'run' => fn (array $f) => self::profit($f)],
            'item-serials' => ['title' => 'Nomor Serial Item', 'group' => 'Persediaan', 'filters' => [Kit::select('department_id', 'Departemen', 'departments'), Kit::select('status', 'Status', 'serial_status'), Kit::text()], 'run' => fn (array $f) => self::serials($f)],
            'worksheet' => ['title' => 'Neraca Lajur', 'group' => 'Keuangan', 'filters' => $range, 'run' => fn (array $f) => self::worksheet($f)],
        ];
    }

    private static function commission(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $returns = Kit::table('sale_returns', 'r')->groupBy('r.sale_id')->selectRaw('r.sale_id, SUM(r.total) AS ret');

        $rows = Kit::table('sale_salespeople', 'ss', false)
            ->join('sales as s', 's.id', '=', 'ss.sale_id')
            ->join('salespersons as sp', 'sp.id', '=', 'ss.salesperson_id')
            ->leftJoinSub($returns, 'rt', 'rt.sale_id', '=', 's.id')
            ->whereNull('s.deleted_at')->whereBetween('s.date', [$from, $to])
            ->when(! empty($f['salesperson_id']), fn ($q) => $q->where('ss.salesperson_id', (int) $f['salesperson_id']))
            ->groupBy('sp.id', 'sp.code', 'sp.name', 'sp.commission_pct')->orderBy('sp.code')
            ->selectRaw('sp.code, sp.name, sp.commission_pct AS pct, COUNT(DISTINCT s.id) AS n')
            ->selectRaw('SUM(s.total * ss.share_pct / 100) AS gross')
            ->selectRaw('SUM(COALESCE(rt.ret, 0) * ss.share_pct / 100) AS returns')
            ->get()
            ->map(function ($r) {
                $base = bcsub(Decimal::round((string) $r->gross, 2), Decimal::round((string) $r->returns, 2), 2);

                return [
                    'code' => $r->code, 'name' => $r->name, 'pct' => $r->pct, 'n' => (string) $r->n, 'gross' => Decimal::round((string) $r->gross, 2),
                    'returns' => Decimal::round((string) $r->returns, 2), 'base' => $base, 'commission' => Decimal::round(bcdiv(bcmul($base, (string) $r->pct, 6), '100', 6), 2),
                ];
            })->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Sales'), Kit::col('pct', 'Komisi (%)', 'qty'), Kit::col('n', 'Jumlah faktur'),
            Kit::col('gross', 'Penjualan (bagian)', 'money', true), Kit::col('returns', 'Retur (bagian)', 'money', true),
            Kit::col('base', 'Dasar komisi', 'money', true), Kit::col('commission', 'Komisi', 'money', true),
        ], $rows, 'Bagian = total faktur x persentase sales pada faktur. Retur jual atas faktur tersebut (semua tanggal) dikurangkan.');
    }

    private static function cards(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('sale_payments', 'p', false)
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->leftJoin('banks as b', 'b.id', '=', 'p.bank_id')
            ->whereNull('s.deleted_at')->whereIn('p.method', ['debit', 'credit_card'])->whereBetween('s.date', [$from, $to])
            ->when(! empty($f['bank_id']), fn ($q) => $q->where('p.bank_id', (int) $f['bank_id']))
            ->orderBy('b.name')->orderBy('s.date')->orderBy('s.id')->limit(20000)
            ->get(['s.number', 's.date', 'b.name as bank', 'p.method', 'p.amount'])
            ->map(fn ($r) => ['bank' => $r->bank, 'number' => $r->number, 'date' => Kit::date($r->date), 'method' => $r->method === 'debit' ? 'Kartu debit' : 'Kartu kredit', 'amount' => $r->amount])->all();

        return new ReportResult([
            Kit::col('bank', 'Bank'), Kit::col('number', 'Faktur'), Kit::col('date', 'Tanggal', 'date'), Kit::col('method', 'Jenis kartu'), Kit::col('amount', 'Jumlah', 'money', true),
        ], $rows);
    }

    /** Lapisan FIFO yang dikonsumsi tiap baris penjualan ditelusuri ke pembelian asalnya. */
    private static function bySupplier(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('sale_lines', 'l', false)
            ->join('sales as s', 's.id', '=', 'l.sale_id')
            ->join('stock_movements as m', fn ($j) => $j->on('m.source_line_id', '=', 'l.id')->where('m.source_type', 'sale')->whereNull('m.reversed_by')->whereNull('m.reversal_of_id'))
            ->join('stock_consumptions as c', 'c.movement_id', '=', 'm.id')
            ->join('stock_layers as y', 'y.id', '=', 'c.layer_id')
            ->leftJoin('purchases as p', fn ($j) => $j->on('p.id', '=', 'y.source_id')->where('y.source_type', 'purchase'))
            ->leftJoin('suppliers as sp', 'sp.id', '=', 'p.supplier_id')
            ->whereNull('s.deleted_at')->whereBetween('s.date', [$from, $to])
            ->when(! empty($f['supplier_id']), fn ($q) => $q->where('p.supplier_id', (int) $f['supplier_id']))
            ->groupBy('sp.id', 'sp.name')->orderByRaw('sp.name nulls last')
            ->selectRaw("COALESCE(sp.name, 'Tanpa supplier (saldo awal/penyesuaian)') AS supplier")
            ->selectRaw('SUM(c.qty_base) AS qty, SUM(c.value) AS cost')
            ->selectRaw('SUM(CASE WHEN l.cogs > 0 THEN l.total * c.value / l.cogs ELSE 0 END) AS sales')
            ->get()
            ->map(fn ($r) => ['supplier' => $r->supplier, 'qty' => $r->qty, 'sales' => Decimal::round((string) $r->sales, 2), 'cost' => Decimal::round((string) $r->cost, 2)])->all();

        return new ReportResult([
            Kit::col('supplier', 'Supplier'), Kit::col('qty', 'Qty terjual (dasar)', 'qty'), Kit::col('sales', 'Nilai penjualan (alokasi)', 'money', true), Kit::col('cost', 'HPP', 'money', true),
        ], $rows, 'Dihitung dari lapisan FIFO yang terpakai; nilai penjualan dialokasikan sebanding HPP baris. Rakitan dihitung lewat komponennya.');
    }

    private static function serials(array $f): ReportResult
    {
        $labels = ['in_stock' => 'Di gudang', 'sold' => 'Terjual', 'returned' => 'Diretur ke supplier'];
        $q = Kit::table('item_serials', 's', false)->join('items as i', 'i.id', '=', 's.item_id')->join('departments as d', 'd.id', '=', 's.department_id')
            ->when(! empty($f['department_id']), fn ($w) => $w->where('s.department_id', (int) $f['department_id']))
            ->when(! empty($f['status']) && isset($labels[$f['status']]), fn ($w) => $w->where('s.status', $f['status']));
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name', 's.serial']);

        $rows = $q->orderBy('i.code')->orderBy('s.serial')->limit(20000)->get(['i.code', 'i.name', 's.serial', 'd.name as dept', 's.status'])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'serial' => $r->serial, 'dept' => $r->dept, 'status' => $labels[$r->status] ?? $r->status])->all();

        return new ReportResult([Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('serial', 'Nomor serial'), Kit::col('dept', 'Gudang'), Kit::col('status', 'Status')], $rows);
    }

    private static function points(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $q = Kit::table('customer_point_ledger', 'p', false)->join('customers as c', 'c.id', '=', 'p.customer_id');
        Kit::like($q, (string) ($f['search'] ?? ''), ['c.code', 'c.name']);

        $rows = $q->groupBy('c.id', 'c.code', 'c.name')->orderBy('c.code')->limit(20000)
            ->selectRaw('c.code, c.name')
            ->selectRaw("COALESCE(SUM(p.points) FILTER (WHERE p.date < ?), 0) AS opening", [$from])
            ->selectRaw("COALESCE(SUM(p.points) FILTER (WHERE p.date BETWEEN ? AND ? AND p.points > 0), 0) AS earned", [$from, $to])
            ->selectRaw("COALESCE(-SUM(p.points) FILTER (WHERE p.date BETWEEN ? AND ? AND p.points < 0), 0) AS redeemed", [$from, $to])
            ->selectRaw('COALESCE(SUM(p.points) FILTER (WHERE p.date <= ?), 0) AS closing', [$to])
            ->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'opening' => (string) $r->opening, 'earned' => (string) $r->earned, 'redeemed' => (string) $r->redeemed, 'closing' => (string) $r->closing])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Pelanggan'), Kit::col('opening', 'Saldo awal', 'qty'), Kit::col('earned', 'Diperoleh', 'qty'),
            Kit::col('redeemed', 'Ditukar', 'qty'), Kit::col('closing', 'Saldo akhir', 'qty'),
        ], $rows);
    }

    private static function profit(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $dept = ! empty($f['department_id']) ? (int) $f['department_id'] : null;

        $sold = Kit::table('sale_lines', 'l', false)->join('sales as s', 's.id', '=', 'l.sale_id')->whereNull('s.deleted_at')->whereBetween('s.date', [$from, $to])
            ->when($dept, fn ($q) => $q->where('s.department_id', $dept))
            ->groupBy('l.item_id')->selectRaw('l.item_id, SUM(l.qty_base) AS qty, SUM(l.total) AS sales, SUM(l.cogs) AS cogs')->get()->keyBy('item_id');

        $ret = Kit::table('sale_return_lines', 'l', false)->join('sale_returns as r', 'r.id', '=', 'l.return_id')->whereNull('r.deleted_at')->whereBetween('r.date', [$from, $to])
            ->when($dept, fn ($q) => $q->where('r.department_id', $dept))
            ->groupBy('l.item_id')->selectRaw('l.item_id, SUM(l.qty_base) AS qty, SUM(l.amount) AS amount, SUM(l.cogs) AS cogs')->get()->keyBy('item_id');

        $ids = $sold->keys()->merge($ret->keys())->unique()->all();
        $q = Kit::table('items', 'i')->whereIn('i.id', $ids ?: [0]);
        Kit::like($q, (string) ($f['search'] ?? ''), ['i.code', 'i.name']);

        $rows = [];

        foreach ($q->orderBy('i.code')->get(['i.id', 'i.code', 'i.name']) as $i) {
            $s = $sold->get($i->id);
            $r = $ret->get($i->id);
            $net = bcsub((string) ($s->sales ?? 0), (string) ($r->amount ?? 0), 2);
            $cogs = bcsub((string) ($s->cogs ?? 0), (string) ($r->cogs ?? 0), 2);
            $profit = bcsub($net, $cogs, 2);

            $rows[] = [
                'code' => $i->code, 'name' => $i->name, 'qty' => bcsub((string) ($s->qty ?? 0), (string) ($r->qty ?? 0), 4), 'net' => $net, 'cogs' => $cogs, 'profit' => $profit,
                'margin' => bccomp($net, '0', 2) === 0 ? '' : Decimal::round(bcmul(bcdiv($profit, $net, 6), '100', 6), 2),
            ];
        }

        usort($rows, fn ($a, $b) => bccomp($b['profit'], $a['profit'], 2));

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Item'), Kit::col('qty', 'Qty bersih (dasar)', 'qty'), Kit::col('net', 'Penjualan bersih', 'money', true),
            Kit::col('cogs', 'HPP bersih', 'money', true), Kit::col('profit', 'Laba kotor', 'money', true), Kit::col('margin', 'Margin %', 'qty'),
        ], $rows, 'Penjualan dan HPP dikurangi retur jual pada periode yang sama; urut dari laba terbesar.');
    }

    private static function worksheet(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $pl = "('revenue','cogs','expense')";

        $data = Kit::table('accounts', 'a')
            ->join('journal_lines as l', 'l.account_id', '=', 'a.id')
            ->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.date', '<=', $to)
            ->whereRaw("(a.type NOT IN {$pl} OR (j.date >= ? AND (j.source_type IS NULL OR j.source_type <> 'year_closing')))", [$from])
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')->orderBy('a.code')
            ->selectRaw('a.code, a.name, a.type')
            ->selectRaw('COALESCE(SUM(l.debit - l.credit) FILTER (WHERE NOT j.is_manual), 0) AS ns')
            ->selectRaw('COALESCE(SUM(l.debit - l.credit) FILTER (WHERE j.is_manual), 0) AS adj')
            ->get();

        $split = fn (string $v) => [bccomp($v, '0', 2) > 0 ? $v : '0.00', bccomp($v, '0', 2) < 0 ? ltrim($v, '-') : '0.00'];
        $rows = [];
        $profit = '0.00';

        foreach ($data as $a) {
            $ns = Decimal::round((string) $a->ns, 2);
            $adj = Decimal::round((string) $a->adj, 2);
            $after = bcadd($ns, $adj, 2);

            if (bccomp($after, '0', 2) === 0 && bccomp($ns, '0', 2) === 0) {
                continue;
            }

            $isPl = in_array($a->type, self::PL, true);
            [$nsD, $nsK] = $split($ns);
            [$adjD, $adjK] = $split($adj);
            [$asD, $asK] = $split($after);
            $zero = ['0.00', '0.00'];
            [$lrD, $lrK] = $isPl ? [$asD, $asK] : $zero;
            [$nrD, $nrK] = $isPl ? $zero : [$asD, $asK];

            if ($isPl) {
                $profit = bcsub($profit, $after, 2); // pendapatan (kredit) menambah laba
            }

            $rows[] = ['code' => $a->code, 'name' => $a->name, 'ns_d' => $nsD, 'ns_k' => $nsK, 'adj_d' => $adjD, 'adj_k' => $adjK, 'as_d' => $asD, 'as_k' => $asK, 'lr_d' => $lrD, 'lr_k' => $lrK, 'nr_d' => $nrD, 'nr_k' => $nrK];
        }

        // Laba (rugi) bersih menyeimbangkan kolom laba rugi dan neraca.
        $rows[] = [
            'code' => '', 'name' => 'Laba (rugi) bersih', 'ns_d' => '0.00', 'ns_k' => '0.00', 'adj_d' => '0.00', 'adj_k' => '0.00', 'as_d' => '0.00', 'as_k' => '0.00',
            'lr_d' => bccomp($profit, '0', 2) > 0 ? $profit : '0.00', 'lr_k' => bccomp($profit, '0', 2) < 0 ? ltrim($profit, '-') : '0.00',
            'nr_d' => bccomp($profit, '0', 2) < 0 ? ltrim($profit, '-') : '0.00', 'nr_k' => bccomp($profit, '0', 2) > 0 ? $profit : '0.00',
        ];

        $cols = [Kit::col('code', 'Kode'), Kit::col('name', 'Akun')];

        foreach (['ns' => 'Neraca saldo', 'adj' => 'Penyesuaian', 'as' => 'Setelah penyesuaian', 'lr' => 'Laba rugi', 'nr' => 'Neraca'] as $k => $label) {
            $cols[] = Kit::col("{$k}_d", "{$label} D", 'money', true);
            $cols[] = Kit::col("{$k}_k", "{$label} K", 'money', true);
        }

        return new ReportResult($cols, $rows, 'Penyesuaian = jurnal manual [VERIFIKASI]. Akun laba rugi berisi mutasi periode, akun neraca saldo kumulatif.');
    }
}
