<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\PeriodGuard;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class ReverseJournal
{
    public function __construct(private PostJournal $post) {}

    public function handle(Journal $journal, CarbonInterface|string|null $date = null, ?string $memo = null): Journal
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('ReverseJournal wajib dipanggil di dalam transaksi database (BR-13).');
        }

        $original = Journal::query()->whereKey($journal->id)->lockForUpdate()->firstOrFail();

        if ($original->reversed_by !== null || $original->reversal_of_id !== null) {
            throw ValidationException::withMessages(['journal' => 'Jurnal ini sudah dibalik atau merupakan jurnal pembalik.']);
        }

        PeriodGuard::assertOpen($original->date, 'journal');

        $lines = $original->lines()->get()->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => $l->credit,
            'credit' => $l->debit,
            'memo' => $l->memo,
        ])->all();

        $reversal = $this->post->handle(
            $date ?? now(),
            $lines,
            $original->source_type,
            $original->source_id,
            $memo ?? "Pembalik {$original->number}",
            false,
            $original->id,
        );

        $original->forceFill(['reversed_by' => $reversal->id])->save();

        return $reversal;
    }
}