<?php

namespace App\Domain\Sales\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SaleLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = [
        'order_line_id',
        'sale_id', 'item_id', 'unit_id', 'qty', 'qty_base', 'price', 'disc1', 'disc2', 'disc3',
        'line_discount', 'gross', 'net', 'total', 'cogs',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4', 'qty_base' => 'decimal:4', 'price' => 'decimal:4',
            'disc1' => 'decimal:2', 'disc2' => 'decimal:2', 'disc3' => 'decimal:2',
            'line_discount' => 'decimal:2', 'gross' => 'decimal:2', 'net' => 'decimal:2',
            'total' => 'decimal:2', 'cogs' => 'decimal:2',
        ];
    }
}