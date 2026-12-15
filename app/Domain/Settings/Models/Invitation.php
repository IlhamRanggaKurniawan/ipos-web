<?php

namespace App\Domain\Settings\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Invitation extends Model
{
    use BelongsToCompany;

    protected $fillable = ['token_hash', 'role_name', 'email', 'expires_at', 'used_at', 'used_by', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
