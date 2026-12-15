<?php

namespace App\Domain\Reports\Definitions;

use App\Domain\Accounting\JournalSources;
use App\Domain\Reports\ReportResult;
use App\Support\Decimal;

final class AccountingReports
{
    private const TYPES = ['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'revenue' => 'Pendapatan', 'cogs' => 'Harga pokok', 'expense' => 'Beban'];

    public static function definitions(): array
    {
        $g = 'Akuntansi';
        $range = [Kit::from(), Kit::to()];

        return [
            'accounts-list' => ['title' => 'Daftar Akun', 'group' => $g, 'filters' => [Kit::text()], 'run' => fn (array $f) => self::accounts($f)],
            'cash-transactions' => ['title' => 'Kas Masuk/Keluar/Transfer', 'group' => $g,
                'filters' => [...$range, ['key' => 'type', 'label' => 'Jenis', 'type' => 'select', 'values' => [['value' => 'in', 'label' => 'Kas masuk'], ['value' => 'out', 'label' => 'Kas keluar'], ['value' => 'transfer', 'label' => 'Transfer kas']]]],
                'run' => fn (array $f) => self::cash($f)],
            'journals' => ['title' => 'Jurnal', 'group' => $g,
                'filters' => [...$range, ['key' => 'source', 'label' => 'Sumber', 'type' => 'select', 'values' => [['value' => 'manual', 'label' => 'Manual'], ['value' => 'auto', 'label' => 'Otomatis']]], Kit::text()],
                'run' => fn (array $f) => self::journals($f)],
            'general-ledger' => ['title' => 'Buku Besar', 'group' => $g, 'filters' => [Kit::select('account_id', 'Akun', 'accounts'), ...$range], 'run' => fn (array $f) => self::ledger($f)],
            'trial-balance' => ['title' => 'Neraca Saldo', 'group' => $g, 'filters' => $range, 'run' => fn (array $f) => self::trialBalance($f)],
            'income-statement' => ['title' => 'Laba Rugi', 'group' => 'Keuangan', 'filters' => $range, 'run' => fn (array $f) => self::incomeStatement($f)],
            'balance-sheet' => ['title' => 'Neraca', 'group' => 'Keuangan', 'filters' => [Kit::asOf()], 'run' => fn (array $f) => self::balanceSheet($f)],
        ];
    }

    private static function accounts(array $f): ReportResult
    {
        $q = Kit::table('accounts', 'a')->leftJoin('accounts as p', 'p.id', '=', 'a.parent_id');
        Kit::like($q, (string) ($f['search'] ?? ''), ['a.code', 'a.name']);

        $rows = $q->orderBy('a.code')->limit(20000)->get(['a.code', 'a.name', 'a.type', 'a.normal_balance', 'a.is_cash', 'p.code as parent'])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'type' => self::TYPES[$r->type] ?? $r->type, 'normal' => $r->normal_balance === 'debit' ? 'Debit' : 'Kredit', 'cash' => $r->is_cash ? 'Ya' : '', 'parent' => $r->parent])->all();

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Nama akun'), Kit::col('type', 'Tipe'), Kit::col('normal', 'Saldo normal'),
            Kit::col('cash', 'Kas/bank'), Kit::col('parent', 'Induk'),
        ], $rows);
    }

    private static function cash(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $rows = Kit::table('cash_transactions', 't')
            ->join('accounts as af', 'af.id', '=', 't.account_from')
            ->join('accounts as at', 'at.id', '=', 't.account_to')
            ->whereBetween('t.date', [$from, $to])
            ->when(! empty($f['type']), fn ($q) => $q->where('t.type', $f['type']))
            ->orderBy('t.date')->orderBy('t.id')->limit(20000)
            ->get(['t.number', 't.date', 't.type', 'af.code as fc', 'af.name as fn', 'at.code as tc', 'at.name as tn', 't.amount', 't.memo'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'type' => ['in' => 'Kas masuk', 'out' => 'Kas keluar', 'transfer' => 'Transfer kas'][$r->type] ?? $r->type,
                'from' => "{$r->fc} - {$r->fn}", 'to' => "{$r->tc} - {$r->tn}", 'amount' => $r->amount, 'memo' => $r->memo,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('type', 'Jenis'), Kit::col('from', 'Dari akun (kredit)'),
            Kit::col('to', 'Ke akun (debit)'), Kit::col('amount', 'Jumlah', 'money', true), Kit::col('memo', 'Keterangan'),
        ], $rows);
    }

    private static function journals(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $q = Kit::table('journal_lines', 'l', false)
            ->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereBetween('j.date', [$from, $to])
            ->when(($f['source'] ?? '') === 'manual', fn ($q) => $q->where('j.is_manual', true))
            ->when(($f['source'] ?? '') === 'auto', fn ($q) => $q->where('j.is_manual', false));
        Kit::like($q, (string) ($f['search'] ?? ''), ['j.number', 'j.memo', 'a.name']);

        $rows = $q->orderBy('j.date')->orderBy('j.id')->orderBy('l.id')->limit(20000)
            ->get(['j.number', 'j.date', 'j.source_type', 'a.code', 'a.name', 'l.debit', 'l.credit', 'j.memo'])
            ->map(fn ($r) => [
                'number' => $r->number, 'date' => Kit::date($r->date), 'source' => JournalSources::label($r->source_type), 'account' => "{$r->code} - {$r->name}",
                'debit' => $r->debit, 'credit' => $r->credit, 'memo' => $r->memo,
            ])->all();

        return new ReportResult([
            Kit::col('number', 'Nomor'), Kit::col('date', 'Tanggal', 'date'), Kit::col('source', 'Sumber'), Kit::col('account', 'Akun'),
            Kit::col('debit', 'Debit', 'money', true), Kit::col('credit', 'Kredit', 'money', true), Kit::col('memo', 'Keterangan'),
        ], $rows);
    }

    private static function ledger(array $f): ReportResult
    {
        $cols = [
            Kit::col('date', 'Tanggal', 'date'), Kit::col('number', 'Jurnal'), Kit::col('memo', 'Keterangan'),
            Kit::col('debit', 'Debit', 'money', true), Kit::col('credit', 'Kredit', 'money', true), Kit::col('balance', 'Saldo (D-K)', 'money'),
        ];

        if (empty($f['account_id'])) {
            return new ReportResult($cols, [], 'Pilih akun terlebih dahulu.');
        }

        [$from, $to] = Kit::range($f);
        $base = fn () => Kit::table('journal_lines', 'l', false)->join('journals as j', 'j.id', '=', 'l.journal_id')->where('l.account_id', (int) $f['account_id']);

        $opening = (string) ($base()->where('j.date', '<', $from)->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) AS b')->value('b') ?? '0');
        $balance = Decimal::round($opening, 2);
        $rows = [['date' => $from, 'number' => '', 'memo' => 'Saldo awal', 'debit' => null, 'credit' => null, 'balance' => $balance]];

        foreach ($base()->whereBetween('j.date', [$from, $to])->orderBy('j.date')->orderBy('j.id')->orderBy('l.id')->limit(20000)->get(['j.date', 'j.number', 'j.memo', 'l.debit', 'l.credit']) as $r) {
            $balance = bcadd($balance, bcsub((string) $r->debit, (string) $r->credit, 2), 2);
            $rows[] = ['date' => Kit::date($r->date), 'number' => $r->number, 'memo' => $r->memo, 'debit' => $r->debit, 'credit' => $r->credit, 'balance' => $balance];
        }

        return new ReportResult($cols, $rows, 'Saldo positif = debit, negatif = kredit.');
    }

    private static function trialBalance(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);

        $data = Kit::table('accounts', 'a')
            ->leftJoin('journal_lines as l', fn ($j) => $j->on('l.account_id', '=', 'a.id'))
            ->leftJoin('journals as j', fn ($j) => $j->on('j.id', '=', 'l.journal_id')->where('j.date', '<=', $to))
            ->groupBy('a.id', 'a.code', 'a.name')->orderBy('a.code')->limit(5000)
            ->selectRaw('a.code, a.name')
            ->selectRaw('COALESCE(SUM(CASE WHEN j.date < ? THEN l.debit - l.credit END), 0) AS opening', [$from])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.date >= ? THEN l.debit END), 0) AS debit', [$from])
            ->selectRaw('COALESCE(SUM(CASE WHEN j.date >= ? THEN l.credit END), 0) AS credit', [$from])
            ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) AS closing')
            ->get();

        $rows = [];

        foreach ($data as $r) {
            if (bccomp((string) $r->opening, '0', 2) === 0 && bccomp((string) $r->debit, '0', 2) === 0 && bccomp((string) $r->credit, '0', 2) === 0) {
                continue;
            }

            $closing = Decimal::round((string) $r->closing, 2);
            $rows[] = [
                'code' => $r->code, 'name' => $r->name, 'opening' => $r->opening, 'debit' => $r->debit, 'credit' => $r->credit,
                'end_debit' => bccomp($closing, '0', 2) > 0 ? $closing : '0', 'end_credit' => bccomp($closing, '0', 2) < 0 ? ltrim($closing, '-') : '0',
            ];
        }

        return new ReportResult([
            Kit::col('code', 'Kode'), Kit::col('name', 'Akun'), Kit::col('opening', 'Saldo awal (D-K)', 'money'), Kit::col('debit', 'Mutasi debit', 'money', true),
            Kit::col('credit', 'Mutasi kredit', 'money', true), Kit::col('end_debit', 'Saldo akhir debit', 'money', true), Kit::col('end_credit', 'Saldo akhir kredit', 'money', true),
        ], $rows);
    }

    /** Saldo per akun menurut tipe, tanpa jurnal penutup tahun agar laporan tahun tertutup tetap utuh. */
    private static function balances(array $types, ?string $from, string $to, bool $withClosing): array
    {
        return Kit::table('journal_lines', 'l', false)
            ->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.type', $types)->where('j.date', '<=', $to)
            ->when($from, fn ($q) => $q->where('j.date', '>=', $from))
            ->when(! $withClosing, fn ($q) => $q->where(fn ($w) => $w->whereNull('j.source_type')->orWhere('j.source_type', '<>', 'year_closing')))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')->orderBy('a.code')
            ->havingRaw('SUM(l.debit) <> SUM(l.credit)')
            ->selectRaw('a.code, a.name, a.type, SUM(l.debit - l.credit) AS net')
            ->get()->all();
    }

    private static function section(array &$rows, string $title, array $accounts, bool $creditNormal, string $totalLabel): string
    {
        $rows[] = ['code' => '', 'name' => $title, 'amount' => null, '_style' => 'header'];
        $total = '0.00';

        foreach ($accounts as $a) {
            $amount = Decimal::round($creditNormal ? bcmul((string) $a->net, '-1', 4) : (string) $a->net, 2);
            $total = bcadd($total, $amount, 2);
            $rows[] = ['code' => $a->code, 'name' => $a->name, 'amount' => $amount];
        }

        $rows[] = ['code' => '', 'name' => $totalLabel, 'amount' => $total, '_style' => 'sub'];

        return $total;
    }

    private static function incomeStatement(array $f): ReportResult
    {
        [$from, $to] = Kit::range($f);
        $all = self::balances(['revenue', 'cogs', 'expense'], $from, $to, false);
        $by = fn (string $t) => array_values(array_filter($all, fn ($a) => $a->type === $t));
        $rows = [];

        $revenue = self::section($rows, 'Pendapatan', $by('revenue'), true, 'Total pendapatan');
        $cogs = self::section($rows, 'Harga pokok', $by('cogs'), false, 'Total harga pokok');
        $gross = bcsub($revenue, $cogs, 2);
        $rows[] = ['code' => '', 'name' => 'Laba kotor', 'amount' => $gross, '_style' => 'total'];
        $expense = self::section($rows, 'Beban', $by('expense'), false, 'Total beban');
        $rows[] = ['code' => '', 'name' => 'Laba (rugi) bersih', 'amount' => bcsub($gross, $expense, 2), '_style' => 'total'];

        return new ReportResult([Kit::col('code', 'Kode'), Kit::col('name', 'Keterangan'), Kit::col('amount', 'Jumlah', 'money')], $rows);
    }

    private static function balanceSheet(array $f): ReportResult
    {
        $asOf = Kit::asOfDate($f);
        $rows = [];

        $assets = self::section($rows, 'Aset', self::balances(['asset'], null, $asOf, true), false, 'Total aset');
        $liab = self::section($rows, 'Kewajiban', self::balances(['liability'], null, $asOf, true), true, 'Total kewajiban');
        $equity = self::section($rows, 'Ekuitas', self::balances(['equity'], null, $asOf, true), true, 'Total ekuitas');

        // Laba rugi yang belum dipindah ke laba ditahan (jurnal penutup ikut dihitung, jadi tahun tertutup menghasilkan nol).
        $profit = '0.00';

        foreach (self::balances(['revenue', 'cogs', 'expense'], null, $asOf, true) as $a) {
            $profit = bcsub($profit, Decimal::round((string) $a->net, 2), 2);
        }

        $rows[] = ['code' => '', 'name' => 'Laba (rugi) berjalan', 'amount' => $profit, '_style' => 'sub'];
        $rows[] = ['code' => '', 'name' => 'Total kewajiban dan ekuitas', 'amount' => bcadd(bcadd($liab, $equity, 2), $profit, 2), '_style' => 'total'];

        $diff = bcsub($assets, bcadd(bcadd($liab, $equity, 2), $profit, 2), 2);

        if (bccomp($diff, '0', 2) !== 0) {
            $rows[] = ['code' => '', 'name' => 'Selisih (aset - kewajiban - ekuitas)', 'amount' => $diff, '_style' => 'total'];
        }

        return new ReportResult([Kit::col('code', 'Kode'), Kit::col('name', 'Keterangan'), Kit::col('amount', 'Jumlah', 'money')], $rows);
    }
}
