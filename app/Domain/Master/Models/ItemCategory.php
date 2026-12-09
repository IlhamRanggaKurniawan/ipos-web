<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class ItemCategory extends TenantModel
{
    protected $fillable = ['name'];
}