<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class ItemCategory extends TenantModel
{
    protected $fillable = ['name'];

    public function isInUse(): bool
    {
        return Item::withTrashed()->where('category_id', $this->id)->exists();
    }
}
