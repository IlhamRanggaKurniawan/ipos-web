<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\StockLedger;
use Illuminate\Support\Facades\DB;

/** Buka kembali hanya periode tertutup terakhir; jurnal penutup tahun ikut dibalik pada tanggal aslinya. */
final class ReopenPeriod
{
    public function __construct(private ReverseJournal $reverse) {}

    public function handle(AccountingPeriod $period): void
    {
        DB::transaction(function () use ($period) {
            $latest = AccountingPeriod::query()->orderByDesc('period_end')->lockForUpdate()->first();

            if (! $latest || $latest->id !== $period->id) {
                StockLedger::fail('Hanya periode tertutup terakhir yang dapat dibuka kembali.', 'period');
            }

            $journalId = $period->closing_journal_id;
            $date = $period->period_end;

            $period->balances()->delete();
            $period->delete(); // sebelum dibalik, agar tanggal jurnal penutup sudah terbuka

            if ($journalId) {
                $this->reverse->handle(Journal::query()->findOrFail($journalId), $date, 'Pembalik penutupan tahun');
            }
        });
    }
}
