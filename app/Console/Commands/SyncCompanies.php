<?php

namespace App\Console\Commands;

use App\Domain\Accounting\Actions\ProvisionAccounting;
use App\Domain\Settings\Actions\SyncCompanyRoles;
use App\Domain\Settings\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;

class SyncCompanies extends Command
{
    protected $signature = 'app:sync-companies';

    protected $description = 'Sinkronkan peran/izin dan data awal (akun, penomoran) untuk semua perusahaan.';

    public function handle(SyncCompanyRoles $roles, ProvisionAccounting $accounting): int
    {
        Company::query()->each(function (Company $company) use ($roles, $accounting) {
            CurrentCompany::using($company->id, function () use ($company, $roles, $accounting) {
                $roles->handle($company);
                $accounting->handle();
            });

            $this->line("OK: {$company->name}");
        });

        return self::SUCCESS;
    }
}