<?php

namespace App\Domain\Master\Models;

use App\Domain\Purchasing\Models\PayablePayment;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Models\SalePayment;
use App\Support\Models\TenantModel;

class Bank extends TenantModel
{
    protected $fillable = ['name', 'account_no', 'account_id'];

    public function isInUse(): bool
    {
        return Purchase::withTrashed()->where('bank_id', $this->id)->exists()
            || PurchaseReturn::withTrashed()->where('bank_id', $this->id)->exists() || PayablePayment::withTrashed()->where('bank_id', $this->id)->exists() || SalePayment::query()->where('bank_id', $this->id)->exists() || \App\Domain\Sales\Models\SaleReturn::withTrashed()->where('bank_id', $this->id)->exists()
|| \App\Domain\Sales\Models\ReceivablePayment::withTrashed()->where('bank_id', $this->id)->exists();
    }
}
