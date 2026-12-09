<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Unit extends TenantModel
{
    protected $fillable = ['name'];
}