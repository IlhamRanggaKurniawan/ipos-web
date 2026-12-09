<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\Company;
use App\Domain\Settings\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SaveCompanyProfile
{
    public function handle(Company $company, array $data): Company
    {
        return DB::transaction(function () use ($company, $data) {
            $company->fill(Arr::only($data, ['name', 'address', 'phone']))->save();

            // Dokumen §7.1 menyimpan nama dan alamat di settings; tetap disinkronkan.
            Setting::put('company_name', $company->name);
            Setting::put('company_address', $company->address);

            return $company;
        });
    }
}