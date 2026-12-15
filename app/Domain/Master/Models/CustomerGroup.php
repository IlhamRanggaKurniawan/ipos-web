<?php

namespace App\Domain\Master\Models;

use App\Support\Models\TenantModel;

class CustomerGroup extends TenantModel
{
    protected $fillable = ['name', 'level', 'point_mode', 'point_per_amount', 'point_value'];

    protected static function booted(): void
    {
        parent::booted();

        // BR-10: mode point tidak boleh berubah selama periode pengumpulan berjalan (ada pergerakan poin pelanggan grup ini).
        static::updating(function (self $group) {
            if ($group->isDirty('point_mode')
                && \App\Domain\Sales\Models\CustomerPoint::query()
                    ->whereIn('customer_id', Customer::query()->where('group_id', $group->id)->select('id'))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'point_mode' => 'Mode point tidak dapat diubah karena pelanggan grup ini sudah memiliki pergerakan poin.',
                ]);
            }
        });
    }

    public function isInUse(): bool
    {
        return Customer::query()->where('group_id', $this->id)->exists();
    }
}