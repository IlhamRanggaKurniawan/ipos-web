<?php

namespace App\Domain\Settings\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class NumberSequence extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['doc_type', 'department_id', 'format', 'digits'];

    protected array $auditExcept = ['last_number']; // penghitung naik tiap dokumen; jangan membanjiri audit

    protected function casts(): array
    {
        return ['last_number' => 'integer', 'digits' => 'integer'];
    }
}