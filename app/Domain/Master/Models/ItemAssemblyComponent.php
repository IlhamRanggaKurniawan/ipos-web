<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemAssemblyComponent extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['assembly_item_id', 'component_item_id', 'unit_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4'];
    }

    public function assembly(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'assembly_item_id');
    }

    public function componentItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'component_item_id')->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}