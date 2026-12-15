<?php

namespace App\Domain\Sales\Models;

use App\Domain\Master\Models\Salesperson;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleSalesperson extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'sale_salespeople';

    protected $fillable = ['sale_id', 'salesperson_id', 'share_pct'];

    protected function casts(): array
    {
        return ['share_pct' => 'decimal:2'];
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Salesperson::class)->withTrashed();
    }
}
