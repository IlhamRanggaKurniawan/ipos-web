<?php

namespace App\Domain\Purchasing\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PayablePaymentAllocation extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['payment_id', 'payable_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}