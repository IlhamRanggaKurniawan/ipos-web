<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Brand extends TenantModel
{
    protected $fillable = ['name'];

    public function isInUse(): bool
    {
        return Item::withTrashed()->where('brand_id', $this->id)->exists();
    }
}
