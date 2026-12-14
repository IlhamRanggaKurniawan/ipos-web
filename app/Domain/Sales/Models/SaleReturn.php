<?php

namespace App\Domain\Sales\Models;

use App\Domain\Master\Models\Customer;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturn extends TenantModel
{
    protected $fillable = [
        'number', 'date', 'customer_id', 'department_id', 'sale_id', 'refund_method', 'bank_id', 'total', 'cogs_total', 'memo',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'total' => 'decimal:2', 'cogs_total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleReturnLine::class, 'return_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class)->withTrashed();
    }
}