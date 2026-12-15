<?php

namespace App\Domain\Orders\Models;

use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Supplier;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends TenantModel
{
    protected $fillable = ['number', 'date', 'supplier_id', 'department_id', 'subtotal', 'discount', 'total', 'status', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'order_id');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(PurchaseOrderDeposit::class, 'order_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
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
