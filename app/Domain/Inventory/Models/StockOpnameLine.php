<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockOpnameLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = [
        'opname_id', 'item_id', 'unit_id', 'qty_input', 'system_qty', 'physical_qty', 'diff', 'unit_cost', 'value',
    ];

    protected function casts(): array
    {
        return [
            'qty_input' => 'decimal:4', 'system_qty' => 'decimal:4', 'physical_qty' => 'decimal:4',
            'diff' => 'decimal:4', 'unit_cost' => 'decimal:4', 'value' => 'decimal:2',
        ];
    }
}