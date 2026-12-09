<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockLayer extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'item_id', 'department_id', 'received_at', 'qty_in', 'qty_remaining', 'unit_cost', 'source_type', 'source_id',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'date',
            'qty_in' => 'decimal:4',
            'qty_remaining' => 'decimal:4',
            'unit_cost' => 'decimal:4',
        ];
    }
}