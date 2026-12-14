<?php

namespace App\Domain\Master\Models;

use App\Domain\Sales\Models\ReceivablePayment;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleReturn;
use App\Domain\Settings\Models\Setting;
use App\Support\Models\TenantModel;

class Customer extends TenantModel
{
    protected $fillable = ['code', 'name', 'group_id', 'address', 'phone', 'credit_limit', 'region', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function isInUse(): bool
    {
        return (int) Setting::get('default_customer_id') === $this->id || Sale::withTrashed()->where('customer_id', $this->id)->exists() || SaleReturn::withTrashed()->where('customer_id', $this->id)->exists()
|| ReceivablePayment::withTrashed()->where('customer_id', $this->id)->exists();
    }
}
