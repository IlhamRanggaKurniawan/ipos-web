<?php

namespace App\Support;

final class Decimal
{
    public static function mul(string|int $a, string|int $b, int $scale): string
    {
        return self::round(bcmul((string) $a, (string) $b, $scale + 6), $scale);
    }

    public static function round(string $value, int $scale): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';

        return str_starts_with($value, '-') ? bcsub($value, $half, $scale) : bcadd($value, $half, $scale);
    }

    public static function cmp(string|int $a, string|int $b, int $scale = 4): int
    {
        return bccomp((string) $a, (string) $b, $scale);
    }

    public static function trim(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public static function money(string $value): string
    {
        $formatted = number_format((float) $value, 2, ',', '.');

        return str_ends_with($formatted, ',00') ? substr($formatted, 0, -3) : $formatted;
    }
}
