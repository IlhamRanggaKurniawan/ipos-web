<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockAdjustmentLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['adjustment_id', 'item_id', 'unit_id', 'qty', 'qty_base', 'unit_cost', 'value'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'qty_base' => 'decimal:4', 'unit_cost' => 'decimal:4', 'value' => 'decimal:2'];
    }
}