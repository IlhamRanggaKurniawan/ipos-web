<?php

namespace App\Support\Tenancy;

final class CurrentCompany
{
    private static ?int $override = null;

    public static function id(): ?int
    {
        return self::$override ?? auth()->user()?->company_id;
    }

    public static function using(int $companyId, callable $callback): mixed
    {
        $previous = self::$override;
        self::$override = $companyId;

        try {
            return $callback();
        } finally {
            self::$override = $previous;
        }
    }
}