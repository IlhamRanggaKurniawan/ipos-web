<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Master\Models\Department;
use App\Domain\Master\Models\Item;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpeningStock extends TenantModel
{
    protected $fillable = ['department_id', 'item_id', 'qty', 'unit_cost', 'as_of'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'unit_cost' => 'decimal:4', 'as_of' => 'date'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }
}