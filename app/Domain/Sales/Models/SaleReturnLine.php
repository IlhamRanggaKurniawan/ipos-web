<?php

namespace App\Domain\Sales\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SaleReturnLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['return_id', 'sale_line_id', 'item_id', 'unit_id', 'qty', 'qty_base', 'amount', 'cogs'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'qty_base' => 'decimal:4', 'amount' => 'decimal:2', 'cogs' => 'decimal:2'];
    }
}