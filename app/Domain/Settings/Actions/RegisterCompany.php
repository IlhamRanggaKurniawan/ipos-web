<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\Company;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class RegisterCompany
{
    public function __construct(private ProvisionCompany $provision) {}

    public function handle(array $data, bool $mustChangePassword = false): User
    {
        return DB::transaction(function () use ($data, $mustChangePassword) {
            $company = Company::create(['name' => $data['company_name'], 'status' => 'active']);

            $this->provision->handle($company);

            return CurrentCompany::using($company->id, function () use ($company, $data, $mustChangePassword) {
                app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);

                $user = User::create([
                    'company_id' => $company->id,
                    'name' => $data['name'],
                    'username' => $data['username'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'status' => 'active',
                    'must_change_password' => $mustChangePassword,
                ]);

                $user->assignRole('Administrator');

                return $user;
            });
        });
    }
}