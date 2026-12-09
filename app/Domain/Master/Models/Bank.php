<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class Bank extends TenantModel
{
    protected $fillable = ['name', 'account_no', 'account_id'];
}