<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\PeriodGuard;
use App\Domain\Settings\Actions\NextDocumentNumber;
use App\Support\Decimal;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class PostJournal
{
    public function __construct(private NextDocumentNumber $numbers) {}

    /**
     * @param array<int, array{account_id:int, debit?:string|int, credit?:string|int, memo?:?string}> $lines
     */
    public function handle(
        CarbonInterface|string $date,
        array $lines,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $memo = null,
        bool $manual = false,
        ?int $reversalOfId = null,
    ): Journal {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('PostJournal wajib dipanggil di dalam transaksi database dokumen sumber (BR-13).');
        }

        $date = Carbon::parse($date)->startOfDay();
        PeriodGuard::assertOpen($date);
        $rows = $this->normalize($lines);

        $journal = Journal::create([
            'number' => $this->numbers->handle('journal', null, $date),
            'date' => $date->toDateString(),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'memo' => $memo,
            'is_manual' => $manual,
            'reversal_of_id' => $reversalOfId,
            'created_by' => auth()->id(),
        ]);

        $journal->lines()->createMany($rows);

        return $journal;
    }

    private function normalize(array $lines): array
    {
        if (count($lines) < 2) {
            $this->fail('Jurnal minimal memiliki dua baris.');
        }

        $totalDebit = '0.00';
        $totalCredit = '0.00';
        $rows = [];

        foreach ($lines as $line) {
            $debit = Decimal::round((string) ($line['debit'] ?? 0), 2);
            $credit = Decimal::round((string) ($line['credit'] ?? 0), 2);

            if (bccomp($debit, '0', 2) < 0 || bccomp($credit, '0', 2) < 0) {
                $this->fail('Nilai debit/kredit tidak boleh negatif.');
            }

            if ((bccomp($debit, '0', 2) > 0) === (bccomp($credit, '0', 2) > 0)) {
                $this->fail('Setiap baris jurnal harus berisi debit atau kredit (salah satu saja).');
            }

            $totalDebit = bcadd($totalDebit, $debit, 2);
            $totalCredit = bcadd($totalCredit, $credit, 2);

            $rows[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $line['memo'] ?? null,
            ];
        }

        if (bccomp($totalDebit, $totalCredit, 2) !== 0) {
            $this->fail("Total debit ({$totalDebit}) harus sama dengan total kredit ({$totalCredit}).");
        }

        $this->assertPostable(array_values(array_unique(array_column($rows, 'account_id'))));

        return $rows;
    }

    private function assertPostable(array $accountIds): void
    {
        if (Account::query()->whereIn('id', $accountIds)->count() !== count($accountIds)) {
            $this->fail('Akun jurnal tidak ditemukan pada perusahaan ini.');
        }

        if (Account::query()->whereIn('parent_id', $accountIds)->exists()) {
            $this->fail('Akun induk tidak boleh dijurnal langsung; pilih akun turunannya.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['lines' => $message]);
    }
}