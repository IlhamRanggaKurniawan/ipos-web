<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemSerialEvent extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['serial_id', 'type', 'source_type', 'source_id', 'line_id', 'department_id'];
}
