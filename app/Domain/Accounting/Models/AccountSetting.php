<?php

namespace App\Domain\Accounting\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class AccountSetting extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['key', 'account_id'];

    /** Akun untuk satu kunci setting perkiraan; dipakai pembuat jurnal otomatis. */
    public static function idFor(string $key): int
    {
        return (int) (static::query()->where('key', $key)->value('account_id')
            ?? throw ValidationException::withMessages(['account' => "Setting perkiraan '{$key}' belum diatur."]));
    }
}