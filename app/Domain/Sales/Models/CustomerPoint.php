<?php

namespace App\Domain\Sales\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CustomerPoint extends Model
{
    use BelongsToCompany;

    protected $table = 'customer_point_ledger';

    protected $fillable = ['customer_id', 'sale_id', 'sale_return_id', 'date', 'type', 'points', 'memo'];

    protected function casts(): array
    {
        return ['date' => 'date', 'points' => 'integer'];
    }

    public static function balance(int $customerId): int
    {
        return (int) static::query()->where('customer_id', $customerId)->sum('points');
    }
}
