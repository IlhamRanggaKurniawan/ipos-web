<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\Company;
use App\Domain\Settings\Models\Setting;
use App\Support\Tenancy\CurrentCompany;

final class ProvisionCompany
{
    public function __construct(private SyncCompanyRoles $roles) {}

    public function handle(Company $company): void
    {
        CurrentCompany::using($company->id, function () use ($company) {
            Setting::put('company_name', $company->name);
            Setting::put('decimal_digits', '0');
            Setting::put('default_due_days', '30');

            $this->roles->handle($company);

            // Langkah berikutnya ditambah di sini: master default (2A), akun & setting perkiraan (3), penomoran (4).
            app(\App\Domain\Master\Actions\ProvisionMasterData::class)->handle();
            app(\App\Domain\Accounting\Actions\ProvisionAccounting::class)->handle();
            app(\App\Domain\Inventory\Actions\ProvisionInventory::class)->handle();
            app(\App\Domain\Purchasing\Actions\ProvisionPurchasing::class)->handle();
            app(\App\Domain\Sales\Actions\ProvisionSales::class)->handle();
        });
    }
}