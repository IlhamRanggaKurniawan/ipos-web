<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;

trait RecordsAudit
{
    public static function bootRecordsAudit(): void
    {
        static::created(fn (Model $m) => $m->writeAudit('created', null, Arr::except($m->getAttributes(), $m->auditExcluded())));

        static::updated(function (Model $m) {
            $new = Arr::except($m->getChanges(), $m->auditExcluded());

            if ($new !== []) {
                $m->writeAudit('updated', Arr::only($m->getOriginal(), array_keys($new)), $new);
            }
        });

        static::deleted(fn (Model $m) => $m->writeAudit('deleted', Arr::except($m->getOriginal(), $m->auditExcluded()), null));

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restored(fn (Model $m) => $m->writeAudit('restored', null, null));
        }
    }

    public function writeAudit(string $action, ?array $old, ?array $new): void
    {
        $companyId = method_exists($this, 'auditCompanyId') ? $this->auditCompanyId() : $this->company_id;

        if ($companyId === null) {
            return;
        }

        AuditLog::create([
            'company_id' => $companyId,
            'user_id' => auth()->id(),
            'table_name' => $this->getTable(),
            'record_id' => $this->getKey(),
            'action' => $action,
            'old' => $old,
            'new' => $new,
            'ip_address' => request()?->ip(),
        ]);
    }

    public function auditExcluded(): array
    {
        $extra = property_exists($this, 'auditExcept') ? $this->auditExcept : [];

        return array_merge(
            ['password', 'remember_token', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by'],
            $extra
        );
    }
}