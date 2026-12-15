<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\Invitation;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/** Tautan undangan sekali pakai, berlaku 7 hari. Token hanya disimpan sebagai hash. */
final class AcceptInvitation
{
    public const DAYS = 7;

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{0:Invitation,1:string} undangan dan token mentah (hanya ditampilkan sekali) */
    public function create(string $roleName, ?string $email): array
    {
        $token = Str::random(48);

        $invitation = Invitation::create([
            'token_hash' => self::hash($token),
            'role_name' => $roleName,
            'email' => $email ? mb_strtolower(trim($email)) : null,
            'expires_at' => now()->addDays(self::DAYS),
            'created_by' => auth()->id(),
        ]);

        return [$invitation, $token];
    }

    /** Undangan yang masih berlaku untuk token ini (lintas perusahaan, karena penerima belum login). */
    public static function find(string $token): ?Invitation
    {
        $invitation = Invitation::withoutGlobalScopes()->where('token_hash', self::hash($token))->first();

        return $invitation?->isUsable() ? $invitation : null;
    }

    public function handle(string $token, array $data): User
    {
        return DB::transaction(function () use ($token, $data) {
            $invitation = Invitation::withoutGlobalScopes()->where('token_hash', self::hash($token))->lockForUpdate()->first();

            if (! $invitation || ! $invitation->isUsable()) {
                throw ValidationException::withMessages(['token' => 'Undangan tidak berlaku atau sudah dipakai.']);
            }

            return CurrentCompany::using((int) $invitation->company_id, function () use ($invitation, $data) {
                app(PermissionRegistrar::class)->setPermissionsTeamId((int) $invitation->company_id);

                $user = User::create([
                    'company_id' => $invitation->company_id,
                    'name' => $data['name'],
                    'username' => $data['username'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'status' => 'active',
                    'must_change_password' => false,
                ]);

                $user->assignRole($invitation->role_name);
                $invitation->forceFill(['used_at' => now(), 'used_by' => $user->id])->save();

                return $user;
            });
        });
    }
}
