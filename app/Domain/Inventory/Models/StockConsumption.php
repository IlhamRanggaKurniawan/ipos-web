<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockConsumption extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['movement_id', 'layer_id', 'qty_base', 'unit_cost', 'value'];

    protected function casts(): array
    {
        return ['qty_base' => 'decimal:4', 'unit_cost' => 'decimal:4', 'value' => 'decimal:2'];
    }
}