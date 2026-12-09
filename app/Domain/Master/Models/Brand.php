<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Brand extends TenantModel
{
    protected $fillable = ['name'];
}