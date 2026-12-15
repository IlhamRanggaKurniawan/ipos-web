<?php

namespace App\Domain\Reports\Definitions;

use App\Domain\Reports\ReportResult;

/** Hutang (payable) dan piutang (receivable) dengan satu implementasi berparameter. */
final class DebtReports
{
    private const CFG = [
        'payable' => [
            'table' => 'payables', 'party_table' => 'suppliers', 'party_fk' => 'supplier_id', 'party_label' => 'Supplier', 'party_opt' => 'suppliers',
            'doc_table' => 'purchases', 'doc_fk' => 'purchase_id', 'open_table' => 'opening_payables', 'open_fk' => 'opening_payable_id',
            'pay_table' => 'payable_payments', 'label' => 'Hutang', 'pay_label' => 'Pembayaran Hutang', 'slug' => 'payables',
        ],
        'receivable' => [
            'table' => 'receivables', 'party_table' => 'customers', 'party_fk' => 'customer_id', 'party_label' => 'Pelanggan', 'party_opt' => 'customers',
            'doc_table' => 'sales', 'doc_fk' => 'sale_id', 'open_table' => 'opening_receivables', 'open_fk' => 'opening_receivable_id',
            'pay_table' => 'receivable_payments', 'label' => 'Piutang', 'pay_label' => 'Pembayaran Piutang', 'slug' => 'receivables',
        ],
    ];

    public static function definitions(): array
    {
        $defs = [];

        foreach (self::CFG as $kind => $c) {
            $party = Kit::select($c['party_fk'], $c['party_label'], $c['party_opt']);
            $defs["{$c['slug']}-outstanding"] = ['title' => "{$c['label']} Beredar", 'group' => 'Hutang/Piutang', 'filters' => [Kit::asOf(), $party],
                'run' => fn (array $f) => self::outstanding($kind, $f)];
            $defs["{$c['slug']}-aging"] = ['title' => "Umur {$c['label']}", 'group' => 'Hutang/Piutang', 'filters' => [Kit::asOf(), $party],
                'run' => fn (array $f) => self::aging($kind, $f)];
            $defs["{$kind}-payments"] = ['title' => $c['pay_label'], 'group' => 'Hutang/Piutang', 'filters' => [Kit::from(), Kit::to(), $party],
                'run' => fn (array $f) => self::payments($kind, $f)];
        }

        return $defs;
    }

    private static function base(string $kind, array $f)
    {
        $c = self::CFG[$kind];

        return Kit::table($c['table'], 'x', false)
            ->join("{$c['party_table']} as p", 'p.id', '=', "x.{$c['party_fk']}")
            ->whereRaw('(x.amount - x.paid - x.returned) > 0')
            ->when(! empty($f[$c['party_fk']]), fn ($q) => $q->where("x.{$c['party_fk']}", (int) $f[$c['party_fk']]));
    }

    private static function outstanding(string $kind, array $f): ReportResult
    {
        $c = self::CFG[$kind];
        $asOf = Kit::asOfDate($f);

        $rows = self::base($kind, $f)
            ->leftJoin("{$c['doc_table']} as d", 'd.id', '=', "x.{$c['doc_fk']}")
            ->leftJoin("{$c['open_table']} as o", 'o.id', '=', "x.{$c['open_fk']}")
            ->orderBy('x.due_date')->orderBy('x.id')->limit(20000)
            ->selectRaw('COALESCE(d.number, o.number) AS number, COALESCE(d.date, o.date) AS date, p.name AS party, x.due_date, x.amount, x.paid, x.returned')
            ->selectRaw('(x.amount - x.paid - x.returned) AS outstanding')
            ->selectRaw('GREATEST(0, ?::date - x.due_date) AS days', [$asOf])
            ->get()
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'party' => $r->party, 'due' => Kit::date($r->due_date), 'amount' => $r->amount,
                'paid' => $r->paid, 'returned' => $r->returned, 'outstanding' => $r->outstanding, 'days' => (string) $r->days,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Faktur'), Kit::col('date', 'Tanggal', 'date'), Kit::col('party', $c['party_label']), Kit::col('due', 'Jatuh tempo', 'date'),
            Kit::col('amount', 'Jumlah', 'money', true), Kit::col('paid', 'Dibayar', 'money', true), Kit::col('returned', 'Retur', 'money', true),
            Kit::col('outstanding', 'Sisa', 'money', true), Kit::col('days', 'Hari lewat'),
        ], $rows, "Posisi saat ini; hari lewat dihitung per {$asOf}.");
    }

    private static function aging(string $kind, array $f): ReportResult
    {
        $c = self::CFG[$kind];
        $asOf = Kit::asOfDate($f);
        $o = '(x.amount - x.paid - x.returned)';

        $rows = self::base($kind, $f)->groupBy('p.id', 'p.name')->orderBy('p.name')->limit(5000)
            ->selectRaw('p.name AS party')
            ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE x.due_date >= ?::date), 0) AS not_due", [$asOf])
            ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - x.due_date BETWEEN 1 AND 30), 0) AS d30", [$asOf])
            ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - x.due_date BETWEEN 31 AND 60), 0) AS d60", [$asOf])
            ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - x.due_date BETWEEN 61 AND 90), 0) AS d90", [$asOf])
            ->selectRaw("COALESCE(SUM({$o}) FILTER (WHERE ?::date - x.due_date > 90), 0) AS over90", [$asOf])
            ->selectRaw("COALESCE(SUM({$o}), 0) AS total")
            ->get()
            ->map(fn ($r) => ['party' => $r->party, 'not_due' => $r->not_due, 'd30' => $r->d30, 'd60' => $r->d60, 'd90' => $r->d90, 'over90' => $r->over90, 'total' => $r->total])->all();

        return new ReportResult([
            Kit::col('party', $c['party_label']), Kit::col('not_due', 'Belum jatuh tempo', 'money', true), Kit::col('d30', '1-30 hari', 'money', true),
            Kit::col('d60', '31-60 hari', 'money', true), Kit::col('d90', '61-90 hari', 'money', true), Kit::col('over90', '> 90 hari', 'money', true),
            Kit::col('total', 'Total', 'money', true),
        ], $rows, "Posisi saat ini, umur dihitung per {$asOf}.");
    }

    private static function payments(string $kind, array $f): ReportResult
    {
        $c = self::CFG[$kind];
        [$from, $to] = Kit::range($f);

        $rows = Kit::table($c['pay_table'], 'x')
            ->join("{$c['party_table']} as p", 'p.id', '=', "x.{$c['party_fk']}")
            ->leftJoin('banks as b', 'b.id', '=', 'x.bank_id')
            ->whereBetween('x.date', [$from, $to])
            ->when(! empty($f[$c['party_fk']]), fn ($q) => $q->where("x.{$c['party_fk']}", (int) $f[$c['party_fk']]))
            ->orderBy('x.date')->orderBy('x.id')->limit(20000)
            ->get(['x.number', 'x.date', 'p.name as party', 'x.payment_method', 'b.name as bank', 'x.total', 'x.memo'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'party' => $r->party,
                'method' => ['cash' => 'Tunai', 'debit' => 'Kartu debit', 'credit_card' => 'Kartu kredit'][$r->payment_method] ?? $r->payment_method,
                'bank' => $r->bank, 'total' => $r->total, 'memo' => $r->memo,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('party', $c['party_label']), Kit::col('method', 'Metode'),
            Kit::col('bank', 'Bank'), Kit::col('total', 'Jumlah', 'money', true), Kit::col('memo', 'Keterangan'),
        ], $rows);
    }
}
