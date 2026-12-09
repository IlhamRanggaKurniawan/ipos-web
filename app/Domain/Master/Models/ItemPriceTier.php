<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemPriceTier extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['item_id', 'unit_id', 'up_to_qty', 'price'];

    protected function casts(): array
    {
        return ['up_to_qty' => 'decimal:4', 'price' => 'decimal:2'];
    }
}