<?php

namespace App\Models;

use App\Domain\Settings\Models\Company;
use App\Support\Audit\RecordsAudit;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable, RecordsAudit, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'username', 'email', 'password', 'status', 'must_change_password'];

    protected $hidden = ['password', 'remember_token'];

    protected array $auditExcept = ['last_login_at'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $v) => Str::lower(trim($v)));
    }

    protected function username(): Attribute
    {
        return Attribute::make(set: fn (string $v) => Str::lower(trim($v)));
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** User tidak memakai global scope (login lintas perusahaan); daftar user wajib memanggil ini. */
    public function scopeOfCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }
}