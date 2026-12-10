<?php

namespace App\Domain\Master\Models;

use App\Domain\Purchasing\Models\PayablePayment;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Support\Models\TenantModel;

class Supplier extends TenantModel
{
    protected $fillable = ['code', 'name', 'address', 'phone', 'email', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function isInUse(): bool
    {

        return Purchase::withTrashed()->where('supplier_id', $this->id)->exists()
            || PurchaseReturn::withTrashed()->where('supplier_id', $this->id)->exists() || PayablePayment::withTrashed()->where('supplier_id', $this->id)->exists();
    }
}
