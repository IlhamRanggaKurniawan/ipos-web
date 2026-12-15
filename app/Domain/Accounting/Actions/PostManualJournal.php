<?php

namespace App\Domain\Accounting\Actions;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\PostableAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PostManualJournal
{
    public function __construct(private PostJournal $journal) {}

    /** BR-13: seimbang atau ditolak (diperiksa PostJournal); akun kendali buku bantu tidak boleh dijurnal manual. */
    public function handle(array $data): Journal
    {
        return DB::transaction(function () use ($data) {
            $control = PostableAccounts::controlIds();

            foreach ($data['lines'] as $line) {
                if (in_array((int) $line['account_id'], $control, true)) {
                    throw ValidationException::withMessages([
                        'lines' => 'Akun piutang, hutang, dan persediaan hanya dapat dijurnal lewat dokumennya (penjualan, pembelian, pembayaran, stok) agar buku bantu tetap sama dengan buku besar.',
                    ]);
                }
            }

            return $this->journal->handle($data['date'], $data['lines'], 'manual', null, $data['memo'], true);
        });
    }
}