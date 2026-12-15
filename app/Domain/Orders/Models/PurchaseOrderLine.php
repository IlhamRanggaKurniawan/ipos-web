<?php

namespace App\Domain\Orders\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['order_id', 'item_id', 'unit_id', 'qty', 'price', 'disc1', 'disc2', 'disc3', 'line_discount', 'net'];
}
