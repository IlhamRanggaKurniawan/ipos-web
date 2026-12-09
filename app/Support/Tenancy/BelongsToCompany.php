<?php

namespace App\Support\Tenancy;

use App\Domain\Settings\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope());

        static::creating(function (Model $model) {
            $model->company_id ??= CurrentCompany::id();

            if ($model->company_id === null) {
                throw new LogicException('company_id wajib terisi (BR-20).');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('company_id')) {
                throw new LogicException('company_id tidak boleh diubah (BR-20).');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}