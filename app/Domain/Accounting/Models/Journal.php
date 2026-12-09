<?php

namespace App\Domain\Accounting\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Journal extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'number', 'date', 'source_type', 'source_id', 'memo', 'is_manual',
        'reversed_by', 'reversal_of_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'is_manual' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function scopeActiveFor($query, string $type, int $id)
    {
        return $query->where('source_type', $type)->where('source_id', $id)
            ->whereNull('reversed_by')->whereNull('reversal_of_id');
    }
}
