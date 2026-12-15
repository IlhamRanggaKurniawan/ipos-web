<?php

namespace App\Domain\Purchasing\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = [
        'purchase_id', 'order_line_id', 'item_id', 'unit_id', 'qty', 'qty_base', 'price', 'disc1', 'disc2', 'disc3', 'net', 'cost', 'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4', 'qty_base' => 'decimal:4', 'price' => 'decimal:4',
            'disc1' => 'decimal:2', 'disc2' => 'decimal:2', 'disc3' => 'decimal:2',
            'net' => 'decimal:2', 'cost' => 'decimal:2', 'unit_cost' => 'decimal:4',
        ];
    }
}