<?php

namespace App\Console\Commands;

use App\Domain\Sales\Actions\ProvisionSales;
use App\Domain\Accounting\Actions\ProvisionAccounting;
use App\Domain\Inventory\Actions\ProvisionInventory;
use App\Domain\Settings\Actions\SyncCompanyRoles;
use App\Domain\Purchasing\Actions\ProvisionPurchasing;
use App\Domain\Settings\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;

class SyncCompanies extends Command
{
    protected $signature = 'app:sync-companies';

    protected $description = 'Sinkronkan peran/izin dan data awal (akun, penomoran) untuk semua perusahaan.';

    public function handle(SyncCompanyRoles $roles, ProvisionAccounting $accounting, ProvisionInventory $inventory, ProvisionPurchasing $purchasing , ProvisionSales $sales): int
    {
        Company::query()->each(function (Company $company) use ($roles, $accounting, $inventory, $purchasing, $sales) {
            CurrentCompany::using($company->id, function () use ($company, $roles, $accounting, $inventory, $purchasing, $sales) {
                $roles->handle($company);
                $accounting->handle();
                $inventory->handle();
                $purchasing->handle();
                $sales->handle();
            });

            $this->line("OK: {$company->name}");
        });

        return self::SUCCESS;
    }
}