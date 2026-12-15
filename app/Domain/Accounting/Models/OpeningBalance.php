<?php

namespace App\Domain\Accounting\Models;

use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpeningBalance extends TenantModel
{
    protected $fillable = ['account_id', 'debit', 'credit', 'as_of'];

    protected function casts(): array
    {
        return ['as_of' => 'date', 'debit' => 'decimal:2', 'credit' => 'decimal:2'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }
}
