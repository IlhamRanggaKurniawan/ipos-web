<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Master\Models\Supplier;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayablePayment extends TenantModel
{
    protected $fillable = ['number', 'date', 'supplier_id', 'payment_method', 'bank_id', 'total', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total' => 'decimal:2'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PayablePaymentAllocation::class, 'payment_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }
}