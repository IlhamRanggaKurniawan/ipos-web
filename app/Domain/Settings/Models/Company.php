<?php

namespace App\Domain\Settings\Models;

use App\Models\User;
use App\Support\Audit\RecordsAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use RecordsAudit, SoftDeletes;

    protected $fillable = ['name', 'address', 'phone', 'status'];

    public function auditCompanyId(): int
    {
        return $this->getKey();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}