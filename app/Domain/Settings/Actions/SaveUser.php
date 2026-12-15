<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Inventory\StockLedger;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Pengguna perusahaan. Administrator terakhir yang aktif tidak boleh dinonaktifkan, dihapus, atau diturunkan perannya. */
final class SaveUser
{
    public function handle(array $data, ?User $user = null): User
    {
        return DB::transaction(function () use ($data, $user) {
            $companyId = (int) CurrentCompany::id();
            app(PermissionRegistrar::class)->setPermissionsTeamId($companyId);

            if ($user && (int) $user->company_id !== $companyId) {
                abort(404);
            }

            $role = Role::query()->where('company_id', $companyId)->where('name', $data['role'])->first()
                ?? StockLedger::fail('Peran tidak ditemukan.', 'role');

            if ($user) {
                $this->assertAdminRemains($user, $data['status'], $role->name);
            }

            $attributes = [
                'name' => $data['name'],
                'email' => $data['email'],
                'username' => $data['username'],
                'status' => $data['status'],
            ];

            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
                $attributes['must_change_password'] = true; // sandi dari Administrator wajib diganti saat masuk
            }

            if ($user) {
                $user->update($attributes);
            } else {
                $user = User::create($attributes + ['company_id' => $companyId]);
            }

            $user->syncRoles([$role->name]);

            return $user;
        });
    }

    public function delete(User $user, ?int $actingId): void
    {
        DB::transaction(function () use ($user, $actingId) {
            app(PermissionRegistrar::class)->setPermissionsTeamId((int) $user->company_id);

            if ($user->id === $actingId) {
                StockLedger::fail('Anda tidak dapat menghapus akun sendiri.', 'user');
            }

            $this->assertAdminRemains($user, 'inactive', '');
            $user->delete();
        });
    }

    private function assertAdminRemains(User $user, string $newStatus, string $newRole): void
    {
        if (! $user->hasRole('Administrator')) {
            return;
        }

        if ($newStatus === 'active' && $newRole === 'Administrator') {
            return;
        }

        $others = User::query()->ofCompany((int) $user->company_id)->where('id', '<>', $user->id)->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('name', 'Administrator'))->count();

        if ($others === 0) {
            StockLedger::fail('Perusahaan harus memiliki sedikitnya satu Administrator aktif.', 'role');
        }
    }
}
