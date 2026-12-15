<?php

namespace App\Domain\Purchasing\Models;

use App\Support\Audit\RecordsAudit;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Payable extends Model
{
    use BelongsToCompany, RecordsAudit;

    protected $fillable = ['purchase_id', 'opening_payable_id', 'supplier_id', 'due_date', 'amount', 'paid', 'returned'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'amount' => 'decimal:2', 'paid' => 'decimal:2', 'returned' => 'decimal:2'];
    }

    public function outstanding(): string
    {
        return bcsub(bcsub($this->amount, $this->paid, 2), $this->returned, 2);
    }
}