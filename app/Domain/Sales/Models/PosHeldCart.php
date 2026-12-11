<?php

namespace App\Domain\Sales\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PosHeldCart extends Model
{
    use BelongsToCompany;

    protected $fillable = ['cashier_id', 'note', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}