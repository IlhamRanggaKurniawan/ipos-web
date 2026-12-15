<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\Models\PeriodBalance;
use App\Domain\Inventory\StockLedger;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Tutup bulanan: kunci periode dan simpan saldo akhir. Desember + tutup tahun: laba rugi berjalan dipindah ke laba ditahan. */
final class ClosePeriod
{
    public function __construct(private PostJournal $journal) {}

    public function handle(int $year, int $month, bool $closeYear = false): AccountingPeriod
    {
        return DB::transaction(function () use ($year, $month, $closeYear) {
            if ($month < 1 || $month > 12) {
                StockLedger::fail('Bulan tidak valid.', 'month');
            }

            if ($closeYear && $month !== 12) {
                StockLedger::fail('Tutup tahunan hanya bersama penutupan bulan Desember.', 'year_closed');
            }

            $end = Carbon::create($year, $month, 1)->endOfMonth()->startOfDay();

            if ($end->gte(now()->startOfDay())) {
                StockLedger::fail('Periode yang belum berakhir tidak dapat ditutup.', 'month');
            }

            $latest = AccountingPeriod::query()->orderByDesc('period_end')->lockForUpdate()->first();

            if ($latest) {
                $expected = $latest->period_end->copy()->addDay();

                if ($expected->year !== $year || $expected->month !== $month) {
                    StockLedger::fail('Periode harus ditutup berurutan; berikutnya: '.$expected->translatedFormat('F Y').'.', 'month');
                }
            }

            $closingJournalId = $closeYear ? $this->closeYear($year, $end) : null;

            $period = AccountingPeriod::create([
                'year' => $year,
                'month' => $month,
                'period_end' => $end->toDateString(),
                'year_closed' => $closeYear,
                'closing_journal_id' => $closingJournalId,
                'closed_at' => now(),
                'closed_by' => auth()->id(),
            ]);

            $balances = DB::table('journal_lines')
                ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                ->where('journals.company_id', $period->company_id)
                ->where('journals.date', '<=', $end->toDateString())
                ->groupBy('journal_lines.account_id')
                ->havingRaw('SUM(journal_lines.debit) <> SUM(journal_lines.credit)')
                ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
                ->get();

            foreach ($balances as $b) {
                PeriodBalance::create(['period_id' => $period->id, 'account_id' => $b->account_id, 'balance' => Decimal::round((string) $b->balance, 2)]);
            }

            return $period;
        });
    }

    /** Jurnal penutup: nolkan semua akun laba rugi s.d. akhir tahun, selisihnya ke Laba Ditahan. */
    private function closeYear(int $year, Carbon $end): ?int
    {
        $rows = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journals.company_id', \App\Support\Tenancy\CurrentCompany::id())
            ->where('journals.date', '<=', $end->toDateString())
            ->whereIn('accounts.type', ['revenue', 'cogs', 'expense'])
            ->groupBy('journal_lines.account_id')
            ->havingRaw('SUM(journal_lines.debit) <> SUM(journal_lines.credit)')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) AS balance')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $lines = [];
        $net = '0.00'; // debit - kredit seluruh akun laba rugi; negatif = laba

        foreach ($rows as $r) {
            $balance = Decimal::round((string) $r->balance, 2);
            $net = bcadd($net, $balance, 2);
            $lines[] = [
                'account_id' => (int) $r->account_id,
                'debit' => bccomp($balance, '0', 2) < 0 ? ltrim($balance, '-') : '0',
                'credit' => bccomp($balance, '0', 2) > 0 ? $balance : '0',
                'memo' => "Penutupan tahun {$year}",
            ];
        }

        if (bccomp($net, '0', 2) !== 0) {
            $lines[] = [
                'account_id' => AccountSetting::idFor('retained_earnings'),
                'debit' => bccomp($net, '0', 2) > 0 ? $net : '0',   // rugi: Laba Ditahan didebit
                'credit' => bccomp($net, '0', 2) < 0 ? ltrim($net, '-') : '0', // laba: Laba Ditahan dikredit
                'memo' => "Laba rugi tahun {$year}",
            ];
        }

        return $this->journal->handle($end, $lines, 'year_closing', $year, "Penutupan tahun {$year}")->id;
    }
}
