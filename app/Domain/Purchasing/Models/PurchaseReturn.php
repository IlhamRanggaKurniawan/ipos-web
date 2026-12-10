<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Supplier;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends TenantModel
{
    protected $fillable = [
        'number', 'date', 'supplier_id', 'department_id', 'purchase_id', 'refund_method', 'bank_id', 'total', 'memo',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class, 'return_id');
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