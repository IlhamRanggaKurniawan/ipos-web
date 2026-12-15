<?php

namespace App\Domain\Accounting\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PeriodBalance extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['period_id', 'account_id', 'balance'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:2'];
    }
}
