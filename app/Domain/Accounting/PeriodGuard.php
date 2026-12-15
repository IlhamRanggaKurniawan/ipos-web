<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Models\AccountingPeriod;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** BR-12: transaksi bertanggal sampai akhir periode tertutup terakhir ditolak. Penutupan berurutan, jadi cukup satu batas. */
final class PeriodGuard
{
    public static function lockedUntil(): ?Carbon
    {
        $end = AccountingPeriod::query()->max('period_end');

        return $end ? Carbon::parse($end)->startOfDay() : null;
    }

    public static function assertOpen(CarbonInterface|string $date, string $key = 'date'): void
    {
        $locked = self::lockedUntil();

        if ($locked && Carbon::parse($date)->startOfDay()->lte($locked)) {
            throw ValidationException::withMessages([
                $key => 'Periode '.Carbon::parse($date)->translatedFormat('F Y').' sudah ditutup (terkunci sampai '.$locked->toDateString().'); transaksi tidak dapat diubah.',
            ]);
        }
    }
}
