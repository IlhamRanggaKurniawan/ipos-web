<?php

namespace App\Domain\Settings\Backup;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Tabel data perusahaan (punya company_id) beserta urutan FK, dibaca dari katalog PostgreSQL. */
final class CompanySchema
{
    /** Bukan data bisnis: identitas, hak akses, audit, dan undangan tidak ikut backup/restore. */
    private const EXCLUDED = ['users', 'companies', 'audit_logs', 'roles', 'model_has_roles', 'model_has_permissions', 'invitations'];

    /** @return array{tables: string[], self_fks: array<string, string[]>, user_fks: array<string, string[]>, fks: array<int, array{child:string, column:string, parent:string}>} */
    public static function describe(): array
    {
        $tables = array_values(array_diff(
            array_map(fn ($r) => $r->table_name, DB::select("SELECT DISTINCT table_name FROM information_schema.columns WHERE column_name = 'company_id' AND table_schema = 'public' ORDER BY 1")),
            self::EXCLUDED,
        ));

        $rows = DB::select("SELECT c.conrelid::regclass::text AS child, c.confrelid::regclass::text AS parent, a.attname AS col
            FROM pg_constraint c JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY (c.conkey)
            WHERE c.contype = 'f' AND c.connamespace = 'public'::regnamespace");

        $deps = array_fill_keys($tables, []);
        $selfFks = [];
        $userFks = [];
        $fks = [];

        foreach ($rows as $r) {
            if (! in_array($r->child, $tables, true)) {
                continue;
            }

            if ($r->parent === 'users') {
                $userFks[$r->child][] = $r->col;
            } elseif ($r->parent === $r->child) {
                $selfFks[$r->child][] = $r->col;
            } elseif (in_array($r->parent, $tables, true)) {
                $deps[$r->child][$r->parent] = true;
                $fks[] = ['child' => $r->child, 'column' => $r->col, 'parent' => $r->parent];
            } elseif ($r->parent !== 'companies') {
                throw new RuntimeException("Tabel {$r->child} mengacu ke {$r->parent} yang tidak ikut backup.");
            }
        }

        return ['tables' => self::sort($deps), 'self_fks' => $selfFks, 'user_fks' => $userFks, 'fks' => $fks];
    }

    /** Induk lebih dulu. */
    private static function sort(array $deps): array
    {
        $ordered = [];
        $pending = $deps;

        while ($pending !== []) {
            $ready = array_keys(array_filter($pending, fn ($d) => array_diff_key($d, array_flip($ordered)) === []));

            if ($ready === []) {
                throw new RuntimeException('Siklus FK antar tabel: '.implode(', ', array_keys($pending)));
            }

            sort($ready);

            foreach ($ready as $t) {
                $ordered[] = $t;
                unset($pending[$t]);
            }
        }

        return $ordered;
    }

    public static function schemaVersion(): string
    {
        return (string) DB::table('migrations')->max('migration');
    }
}
