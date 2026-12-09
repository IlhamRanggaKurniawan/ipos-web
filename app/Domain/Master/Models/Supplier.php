<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Supplier extends TenantModel
{
    protected $fillable = ['code', 'name', 'address', 'phone', 'email', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}