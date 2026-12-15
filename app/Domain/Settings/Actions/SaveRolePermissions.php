<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Inventory\StockLedger;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SaveRolePermissions
{
    public function handle(Role $role, array $permissions): void
    {
        DB::transaction(function () use ($role, $permissions) {
            $this->assertOwn($role);

            if ($role->name === 'Administrator') {
                StockLedger::fail('Hak Administrator tidak dapat diubah.', 'role');
            }

            $valid = array_values(array_intersect(array_unique($permissions), PermissionRegistry::all()));
            app(PermissionRegistrar::class)->setPermissionsTeamId((int) CurrentCompany::id());

            foreach ($valid as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }

            $role->syncPermissions($valid);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    public function create(string $name): Role
    {
        $companyId = (int) CurrentCompany::id();

        if (in_array($name, PermissionRegistry::ROLES, true) || Role::query()->where('company_id', $companyId)->where('name', $name)->exists()) {
            StockLedger::fail('Nama peran sudah dipakai.', 'name');
        }

        return Role::create(['name' => $name, 'guard_name' => 'web', 'company_id' => $companyId]);
    }

    public function delete(Role $role): void
    {
        $this->assertOwn($role);

        if (in_array($role->name, PermissionRegistry::ROLES, true)) {
            StockLedger::fail('Peran bawaan tidak dapat dihapus.', 'role');
        }

        if (DB::table('model_has_roles')->where('role_id', $role->id)->exists()) {
            StockLedger::fail('Peran masih dipakai pengguna.', 'role');
        }

        $role->delete();
    }

    private function assertOwn(Role $role): void
    {
        abort_unless((int) $role->company_id === (int) CurrentCompany::id(), 404);
    }
}
