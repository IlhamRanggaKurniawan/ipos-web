<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Salesperson extends TenantModel
{
    protected $table = 'salespersons';

    protected $fillable = ['code', 'name', 'phone', 'commission_pct', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}