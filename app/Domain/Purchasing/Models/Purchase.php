<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Supplier;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Purchase extends TenantModel
{
    protected $fillable = [
        'number', 'date', 'supplier_id', 'department_id', 'supplier_invoice', 'subtotal', 'discount', 'total',
        'payment_method', 'bank_id', 'due_date', 'memo', 'order_id', 'deposit_applied',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date', 'due_date' => 'date',
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2', 'deposit_applied' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class);
    }

    public function payable(): HasOne
    {
        return $this->hasOne(Payable::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }
}