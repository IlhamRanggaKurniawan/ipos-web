<?php

namespace App\Domain\Settings;

use Carbon\CarbonInterface;

final class NumberFormat
{
    public const TOKENS = ['[CNT]', '[THN]', '[BLN]', '[BLNTHN]', '[DEPT]'];

    public static function render(string $format, int $digits, int $number, ?string $deptCode, CarbonInterface $date): string
    {
        return strtr($format, [
            '[CNT]' => str_pad((string) $number, $digits, '0', STR_PAD_LEFT),
            '[THN]' => $date->format('Y'),
            '[BLN]' => $date->format('m'),
            '[BLNTHN]' => $date->format('my'),
            '[DEPT]' => $deptCode ?? '',
        ]);
    }

    /** @return string|null pesan galat, atau null bila format valid */
    public static function validate(string $format): ?string
    {
        if (substr_count($format, '[CNT]') < 1) {
            return 'Format wajib memuat token [CNT].';
        }

        preg_match_all('/\[[A-Z]+\]/', $format, $found);

        foreach ($found[0] as $token) {
            if (! in_array($token, self::TOKENS, true)) {
                return "Token {$token} tidak dikenal. Token yang tersedia: ".implode(' ', self::TOKENS).'.';
            }
        }

        return null;
    }
}