<?php

namespace App\Domain\Accounting\Models;

use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashTransaction extends TenantModel
{
    protected $fillable = ['number', 'date', 'type', 'account_from', 'account_to', 'amount', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2'];
    }

    public function accountFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_from')->withTrashed();
    }

    public function accountTo(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_to')->withTrashed();
    }
}