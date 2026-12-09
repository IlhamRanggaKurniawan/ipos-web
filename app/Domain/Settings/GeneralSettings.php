<?php

namespace App\Domain\Settings;

use App\Domain\Settings\Models\Setting;

final class GeneralSettings
{
    /** Digit pembulatan setengah ke atas (BR-03), 0-3. */
    public static function decimalDigits(): int
    {
        return (int) Setting::get('decimal_digits', '0');
    }

    /** Jatuh tempo default dalam hari (BR-08), 0-100. */
    public static function defaultDueDays(): int
    {
        return (int) Setting::get('default_due_days', '30');
    }

    public static function defaultCustomerId(): ?int
    {
        $value = Setting::get('default_customer_id');

        return $value === null || $value === '' ? null : (int) $value;
    }
}