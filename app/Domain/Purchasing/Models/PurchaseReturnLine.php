<?php

namespace App\Domain\Purchasing\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseReturnLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['return_id', 'item_id', 'unit_id', 'purchase_line_id', 'qty', 'qty_base', 'unit_cost', 'value'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'qty_base' => 'decimal:4', 'unit_cost' => 'decimal:4', 'value' => 'decimal:2'];
    }
}