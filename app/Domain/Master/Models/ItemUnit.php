<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemUnit extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['item_id', 'unit_id', 'conversion', 'barcode', 'cost_price', 'sell_price'];

    protected function casts(): array
    {
        return ['conversion' => 'decimal:4', 'cost_price' => 'decimal:2', 'sell_price' => 'decimal:2'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}