<?php

namespace App\Domain\Sales\Models;

use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\Department;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends TenantModel
{
    protected $fillable = [
        'number', 'date', 'source', 'customer_id', 'department_id', 'gross_total', 'subtotal', 'discount',
        'total', 'cogs_total', 'due_date', 'memo', 'order_id', 'deposit_applied',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date', 'due_date' => 'date',
            'gross_total' => 'decimal:2', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2',
            'total' => 'decimal:2', 'cogs_total' => 'decimal:2', 'deposit_applied' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function salespeople(): HasMany
    {
        return $this->hasMany(SaleSalesperson::class);
    }

    public function receivable(): HasOne
    {
        return $this->hasOne(Receivable::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }
}