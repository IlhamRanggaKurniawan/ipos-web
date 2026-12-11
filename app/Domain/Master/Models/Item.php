<?php

namespace App\Domain\Master\Models;

use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Purchasing\Models\PurchaseLine;
use App\Domain\Sales\Models\SaleLine;
use App\Support\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends TenantModel
{
    public const TYPES = ['goods', 'service', 'non_inventory', 'assembly'];

    protected $fillable = [
        'code', 'name', 'type', 'category_id', 'brand_id', 'base_unit_id', 'cost_price', 'sell_status',
        'price_mode', 'disc1', 'disc2', 'disc3', 'min_stock', 'track_serial',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'disc1' => 'decimal:2',
            'disc2' => 'decimal:2',
            'disc3' => 'decimal:2',
            'min_stock' => 'decimal:4',
            'track_serial' => 'boolean',
        ];
    }

    /** BR-04: hanya tipe goods yang punya stok. */
    public function hasStock(): bool
    {
        return $this->type === 'goods';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ItemUnit::class);
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(ItemPriceTier::class);
    }

    public function levelPrices(): HasMany
    {
        return $this->hasMany(ItemLevelPrice::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(ItemAssemblyComponent::class, 'assembly_item_id');
    }

    public function isInUse(): bool
    {
        return ItemAssemblyComponent::query()->where('component_item_id', $this->id)->whereHas('assembly')->exists()
            || StockMovement::query()->where('item_id', $this->id)->exists() || SaleLine::query()->where('item_id', $this->id)->exists()
            || PurchaseLine::query()->where('item_id', $this->id)->exists();
    }
}
