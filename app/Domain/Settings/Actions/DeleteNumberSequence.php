<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\NumberSequence;
use Illuminate\Validation\ValidationException;

final class DeleteNumberSequence
{
    public function handle(NumberSequence $sequence): void
    {
        if ($sequence->department_id === null) {
            throw ValidationException::withMessages([
                'delete' => 'Penghitung umum tidak dapat dihapus; hanya penghitung khusus departemen.',
            ]);
        }

        $sequence->delete();
    }
}