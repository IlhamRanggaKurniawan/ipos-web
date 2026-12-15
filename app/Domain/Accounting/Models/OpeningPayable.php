<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Master\Models\Supplier;
use App\Domain\Purchasing\Models\Payable;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OpeningPayable extends TenantModel
{
    protected $fillable = ['number', 'date', 'due_date', 'supplier_id', 'reference', 'amount', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'due_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function ledger(): HasOne
    {
        return $this->hasOne(Payable::class, 'opening_payable_id');
    }
}
