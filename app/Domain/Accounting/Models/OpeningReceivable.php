<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Master\Models\Customer;
use App\Domain\Sales\Models\Receivable;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OpeningReceivable extends TenantModel
{
    protected $fillable = ['number', 'date', 'due_date', 'customer_id', 'reference', 'amount', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'due_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function ledger(): HasOne
    {
        return $this->hasOne(Receivable::class, 'opening_receivable_id');
    }
}
