<?php

namespace App\Support\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

abstract class TenantModel extends Model
{
    use BelongsToCompany, RecordsAudit, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Model $m) {
            $m->created_by ??= auth()->id();
            $m->updated_by ??= auth()->id();
        });

        static::updating(function (Model $m) {
            $m->updated_by = auth()->id();
        });
    }

    /** Dioverride model yang punya pemakaian di tabel lain; mencegah hapus data yang masih dipakai. */
    public function isInUse(): bool
    {
        return false;
    }
}