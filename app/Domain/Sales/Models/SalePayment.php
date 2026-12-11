<?php

namespace App\Domain\Sales\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['sale_id', 'method', 'bank_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}