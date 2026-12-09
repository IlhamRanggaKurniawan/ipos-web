<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockBalance extends Model
{
    use BelongsToCompany;

    protected $fillable = ['item_id', 'department_id', 'qty_base'];

    protected function casts(): array
    {
        return ['qty_base' => 'decimal:4'];
    }
}