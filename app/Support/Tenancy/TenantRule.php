<?php

namespace App\Support\Tenancy;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

final class TenantRule
{
    public static function exists(string $table, string $column = 'id', array $where = []): Exists
    {
        return Rule::exists($table, $column)->where(
            fn ($q) => $q->where('company_id', CurrentCompany::id())->whereNull('deleted_at')->where($where)
        );
    }

    public static function unique(string $table, string $column, ?int $ignoreId = null): Unique
    {
        return Rule::unique($table, $column)
            ->where(fn ($q) => $q->where('company_id', CurrentCompany::id())->whereNull('deleted_at'))
            ->ignore($ignoreId);
    }
}
