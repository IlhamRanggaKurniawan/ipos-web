<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemSerial extends Model
{
    use BelongsToCompany;

    protected $fillable = ['item_id', 'serial', 'department_id', 'status'];
}
