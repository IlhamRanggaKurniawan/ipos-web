<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class CustomerGroup extends TenantModel
{
    protected $fillable = ['name', 'level', 'point_mode', 'point_per_amount', 'point_value'];

    public function isInUse(): bool
    {
        return Customer::query()->where('group_id', $this->id)->exists();
    }
}