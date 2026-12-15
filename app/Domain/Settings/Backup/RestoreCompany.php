<?php

namespace App\Domain\Settings\Backup;

use App\Domain\Inventory\StockLedger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mengganti seluruh data bisnis satu perusahaan dengan isi backup. Semua dalam satu transaksi: gagal berarti tidak ada yang berubah.
 * Keamanan tenant (BR-20): backup harus berasal dari perusahaan yang sama, company_id tiap baris dipaksa, dan setiap acuan FK
 * wajib menunjuk baris perusahaan ini.
 */
final class RestoreCompany
{
    public function handle(int $companyId, string $json, ?int $userId, ?string $ip): array
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ($data['format'] ?? null) !== BackupCompany::FORMAT || ! isset($data['tables']) || ! is_array($data['tables'])) {
            StockLedger::fail('Berkas bukan backup iPos Web yang valid.', 'file');
        }

        if ((int) ($data['company_id'] ?? 0) !== $companyId) {
            StockLedger::fail('Backup ini milik perusahaan lain dan tidak dapat dipulihkan di sini.', 'file');
        }

        if (($data['schema'] ?? null) !== CompanySchema::schemaVersion()) {
            StockLedger::fail('Versi skema backup berbeda dengan aplikasi saat ini; pulihkan memakai versi aplikasi yang sama.', 'file');
        }

        $schema = CompanySchema::describe();

        if (array_diff(array_keys($data['tables']), $schema['tables']) !== []) {
            StockLedger::fail('Backup memuat tabel yang tidak dikenal.', 'file');
        }

        return DB::transaction(function () use ($companyId, $data, $schema, $userId, $ip) {
            // 1. Kosongkan: lepas acuan antar baris satu tabel, lalu hapus anak sebelum induk.
            foreach ($schema['self_fks'] as $table => $columns) {
                DB::table($table)->where('company_id', $companyId)->update(array_fill_keys($columns, null));
            }

            foreach (array_reverse($schema['tables']) as $table) {
                DB::table($table)->where('company_id', $companyId)->delete();
            }

            // 2. Isi ulang berurutan induk ke anak.
            $validUsers = array_flip(User::query()->ofCompany($companyId)->pluck('id')->all());
            $counts = [];

            foreach ($schema['tables'] as $table) {
                $rows = $data['tables'][$table] ?? [];
                $selfCols = $schema['self_fks'][$table] ?? [];
                $userCols = $schema['user_fks'][$table] ?? [];
                $deferred = [];

                foreach (array_chunk($rows, 500) as $chunk) {
                    $insert = [];

                    foreach ($chunk as $row) {
                        $row['company_id'] = $companyId;

                        foreach ($userCols as $c) {
                            if (isset($row[$c]) && ! isset($validUsers[$row[$c]])) {
                                $row[$c] = null;
                            }
                        }

                        foreach ($selfCols as $c) {
                            if (($row[$c] ?? null) !== null) {
                                $deferred[] = [$row['id'], $c, $row[$c]];
                            }

                            $row[$c] = null;
                        }

                        foreach ($row as $k => $v) {
                            if (is_array($v)) {
                                $row[$k] = json_encode($v);
                            }
                        }

                        $insert[] = $row;
                    }

                    DB::table($table)->insert($insert);
                }

                foreach ($deferred as [$id, $column, $value]) {
                    DB::table($table)->where('id', $id)->update([$column => $value]);
                }

                $counts[$table] = count($rows);
            }

            // 3. Semua acuan harus menunjuk baris perusahaan ini.
            foreach ($schema['fks'] as $fk) {
                $bad = DB::table("{$fk['child']} as c")->join("{$fk['parent']} as p", 'p.id', '=', "c.{$fk['column']}")
                    ->where('c.company_id', $companyId)->where('p.company_id', '<>', $companyId)->exists();

                if ($bad) {
                    StockLedger::fail("Backup tidak valid: {$fk['child']}.{$fk['column']} menunjuk data perusahaan lain.", 'file');
                }
            }

            // 4. Sekuens hanya dinaikkan, tidak pernah diturunkan.
            foreach ($schema['tables'] as $table) {
                $seq = DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS s', [$table, 'id'])->s ?? null;

                if ($seq) {
                    DB::statement("SELECT setval(?, GREATEST((SELECT last_value FROM {$seq}), COALESCE((SELECT MAX(id) FROM {$table}), 1)))", [$seq]);
                }
            }

            DB::table('audit_logs')->insert([
                'company_id' => $companyId, 'user_id' => $userId, 'table_name' => 'company', 'record_id' => $companyId, 'action' => 'restored',
                'old' => null, 'new' => json_encode(['backup_created_at' => $data['created_at'] ?? null, 'rows' => array_sum($counts)]),
                'ip_address' => $ip, 'created_at' => now(),
            ]);

            return $counts;
        });
    }
}
