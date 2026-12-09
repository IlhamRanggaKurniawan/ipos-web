<?php

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockMovement extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'item_id', 'department_id', 'date', 'direction', 'qty_base', 'unit_cost', 'value',
        'source_type', 'source_id', 'source_line_id', 'layer_id', 'reversal_of_id', 'reversed_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'qty_base' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'value' => 'decimal:2',
        ];
    }

    /** Pergerakan aktif sebuah dokumen: belum dibalik dan bukan pembalik. */
    public function scopeActiveFor($query, string $type, int $id)
    {
        return $query->where('source_type', $type)->where('source_id', $id)
            ->whereNull('reversed_by')->whereNull('reversal_of_id');
    }

    public function consumptions(): HasMany
    {
        return $this->hasMany(StockConsumption::class, 'movement_id');
    }
}