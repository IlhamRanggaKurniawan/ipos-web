<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Master\Models\Department;
use App\Domain\Settings\Models\NumberSequence;
use App\Domain\Settings\NumberFormat;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NextDocumentNumber
{
    public function handle(string $docType, ?int $departmentId = null, CarbonInterface|string|null $date = null): string
    {
        $date = $date === null ? now() : Carbon::parse($date);

        return DB::transaction(function () use ($docType, $departmentId, $date) {
            // Penghitung per departemen bila ada; jika tidak, pakai penghitung umum.
            $sequence = $this->lock($docType, $departmentId)
                ?? ($departmentId !== null ? $this->lock($docType, null) : null);

            if (! $sequence) {
                throw ValidationException::withMessages(['number' => "Penomoran untuk '{$docType}' belum diatur."]);
            }

            $sequence->last_number = $sequence->last_number + 1;
            $sequence->save();

            return $this->render($sequence, $date, $departmentId);
        });
    }

    private function lock(string $docType, ?int $departmentId): ?NumberSequence
    {
        return NumberSequence::query()
            ->where('doc_type', $docType)
            ->when(
                $departmentId === null,
                fn ($q) => $q->whereNull('department_id'),
                fn ($q) => $q->where('department_id', $departmentId)
            )
            ->lockForUpdate()
            ->first();
    }

    private function render(NumberSequence $sequence, CarbonInterface $date, ?int $departmentId): string
    {
        $dept = $departmentId !== null
            ? (string) Department::query()->whereKey($departmentId)->value('code')
            : null;

        return NumberFormat::render($sequence->format, $sequence->digits, $sequence->last_number, $dept, $date);
    }
}
