<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemLevelPrice extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['item_id', 'unit_id', 'level', 'price'];

    protected function casts(): array
    {
        return ['level' => 'integer', 'price' => 'decimal:2'];
    }
}