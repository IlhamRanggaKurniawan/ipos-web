<?php

namespace App\Domain\Orders\Models;

use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Customer;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleOrder extends TenantModel
{
    protected $fillable = ['number', 'date', 'customer_id', 'department_id', 'subtotal', 'discount', 'total', 'status', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleOrderLine::class, 'order_id');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(SaleOrderDeposit::class, 'order_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function depositTotal(): string
    {
        return (string) ($this->deposits()->sum('amount') ?: '0');
    }
}
