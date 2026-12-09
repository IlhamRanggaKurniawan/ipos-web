<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\DocumentTypes;
use App\Domain\Settings\Models\NumberSequence;
use App\Domain\Settings\NumberFormat;
use Illuminate\Validation\ValidationException;

final class SaveNumberSequence
{
    public function handle(array $data, ?NumberSequence $sequence = null): NumberSequence
    {
        $format = (string) $data['format'];
        $digits = (int) $data['digits'];

        $this->assertFormat($format, $digits);

        if (! $sequence) {
            if (! in_array($data['doc_type'], DocumentTypes::keys(), true)) {
                $this->fail('doc_type', 'Jenis dokumen tidak dikenal.');
            }

            $exists = NumberSequence::query()
                ->where('doc_type', $data['doc_type'])
                ->where('department_id', $data['department_id'])
                ->exists();

            if ($exists) {
                $this->fail('department_id', 'Penghitung untuk jenis dokumen dan departemen ini sudah ada.');
            }

            $sequence = new NumberSequence(['doc_type' => $data['doc_type'], 'department_id' => $data['department_id']]);
        }

        $sequence->format = $format;
        $sequence->digits = $digits;
        $sequence->last_number = (int) $data['last_number'];
        $sequence->save();

        return $sequence;
    }

    private function assertFormat(string $format, int $digits): void
    {
        if ($error = NumberFormat::validate($format)) {
            $this->fail('format', $error);
        }

        $worst = NumberFormat::render($format, $digits, 10 ** $digits - 1, str_repeat('X', 20), now());

        if (mb_strlen($worst) > 50) {
            $this->fail('format', 'Nomor hasil format terlalu panjang (maksimal 50 karakter).');
        }
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}