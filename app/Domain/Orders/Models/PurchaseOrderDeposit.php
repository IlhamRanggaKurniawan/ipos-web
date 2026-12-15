<?php

namespace App\Domain\Orders\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderDeposit extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['order_id', 'date', 'method', 'bank_id', 'amount'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2'];
    }
}
