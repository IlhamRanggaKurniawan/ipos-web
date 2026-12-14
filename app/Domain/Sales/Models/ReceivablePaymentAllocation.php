<?php

namespace App\Domain\Sales\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ReceivablePaymentAllocation extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['payment_id', 'receivable_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}