<?php

namespace App\Domain\Sales\Models;

use App\Domain\Master\Models\Customer;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReceivablePayment extends TenantModel
{
    protected $fillable = ['number', 'date', 'customer_id', 'payment_method', 'bank_id', 'total', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total' => 'decimal:2'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceivablePaymentAllocation::class, 'payment_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}