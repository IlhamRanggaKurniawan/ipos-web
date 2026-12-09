<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Master\Models\Bank;
use App\Support\Models\TenantModel;

class Account extends TenantModel
{
    protected $fillable = ['code', 'name', 'type', 'normal_balance', 'parent_id', 'is_cash', 'is_system'];

    protected function casts(): array
    {
        return ['is_cash' => 'boolean', 'is_system' => 'boolean'];
    }

    public function hasJournalLines(): bool
    {
        return JournalLine::query()->where('account_id', $this->id)->exists();
    }

    public function isInUse(): bool
    {
        return $this->is_system
            || self::query()->where('parent_id', $this->id)->exists()
            || $this->hasJournalLines()
            || AccountSetting::query()->where('account_id', $this->id)->exists()
            || Bank::query()->where('account_id', $this->id)->exists();
    }
}