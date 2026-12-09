<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Unit extends TenantModel
{
    protected $fillable = ['name'];

    public function isInUse(): bool
    {
        return Item::withTrashed()->where('base_unit_id', $this->id)->exists()
            || ItemUnit::query()->where('unit_id', $this->id)->exists();
    }
}
