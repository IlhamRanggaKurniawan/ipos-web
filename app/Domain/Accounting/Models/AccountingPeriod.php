<?php

namespace App\Domain\Accounting\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingPeriod extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['year', 'month', 'period_end', 'year_closed', 'closing_journal_id', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['period_end' => 'date', 'year_closed' => 'boolean', 'closed_at' => 'datetime'];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(PeriodBalance::class, 'period_id');
    }
}
