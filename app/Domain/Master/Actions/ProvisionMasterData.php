<?php

namespace App\Domain\Master\Actions;

use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\CustomerGroup;
use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Unit;
use App\Domain\Settings\Models\Setting;

final class ProvisionMasterData
{
    /** Dipanggil di dalam konteks perusahaan (lihat ProvisionCompany). */
    public function handle(): void
    {
        Unit::create(['name' => 'Pcs']);
        Department::create(['code' => 'UTAMA', 'name' => 'Utama', 'is_store' => true]);

        $group = CustomerGroup::create(['name' => 'Umum', 'level' => 1, 'point_mode' => 'none']);
        $customer = Customer::create(['code' => 'UMUM', 'name' => 'Pelanggan Umum', 'group_id' => $group->id]);

        Setting::put('default_customer_id', (string) $customer->id);
    }
}