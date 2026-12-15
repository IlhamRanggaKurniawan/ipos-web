<?php

namespace App\Domain\Settings\Backup;

use App\Domain\Settings\Models\Company;
use Illuminate\Support\Facades\DB;

/** Menulis backup JSON perusahaan secara bertahap (tanpa memuat seluruh data ke memori). */
final class BackupCompany
{
    public const FORMAT = 'ipos-backup';

    public function stream(int $companyId): void
    {
        $schema = CompanySchema::describe();
        $company = Company::query()->findOrFail($companyId);

        echo '{"format":"'.self::FORMAT.'","version":1,"schema":'.json_encode(CompanySchema::schemaVersion()).',"company_id":'.$companyId
            .',"company_name":'.json_encode($company->name).',"created_at":'.json_encode(now()->toIso8601String()).',"tables":{';

        foreach ($schema['tables'] as $i => $table) {
            echo ($i ? ',' : '').json_encode($table).':[';
            $first = true;

            foreach (DB::table($table)->where('company_id', $companyId)->orderBy('id')->cursor() as $row) {
                echo ($first ? '' : ',').json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
                $first = false;
            }

            echo ']';
            flush();
        }

        echo '}}';
    }
}
