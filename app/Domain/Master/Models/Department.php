<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Department extends TenantModel
{
    protected $fillable = ['code', 'name', 'is_store'];

    protected function casts(): array
    {
        return ['is_store' => 'boolean'];
    }
}