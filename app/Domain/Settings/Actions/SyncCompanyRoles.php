<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\Company;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SyncCompanyRoles
{
    /** Idempoten: menambah izin bawaan yang belum ada, tidak pernah mencabut. */
    public function handle(Company $company): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($company->id);

        foreach (PermissionRegistry::all() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (PermissionRegistry::ROLES as $roleName) {
            $role = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
                'company_id' => $company->id,
            ]);

            $role->givePermissionTo(PermissionRegistry::defaultsFor($roleName));
        }

        $registrar->forgetCachedPermissions();
    }
}