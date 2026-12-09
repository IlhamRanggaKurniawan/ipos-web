<?php

namespace App\Support\Audit;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'user_id', 'table_name', 'record_id', 'action', 'old', 'new', 'ip_address'];

    protected function casts(): array
    {
        return ['old' => 'array', 'new' => 'array'];
    }
}