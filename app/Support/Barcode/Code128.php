<?php

namespace App\Support\Barcode;

/**
 * Pembuat barcode Code 128 (set B, dan set C untuk deretan angka genap) sebagai SVG.
 * Ditulis sendiri agar tidak butuh paket tambahan; spesifikasi menyebut JsBarcode (penyimpangan dicatat di CHANGELOG).
 */
final class Code128
{
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_B = 104;
    private const START_C = 105;
    private const CODE_B = 100;
    private const CODE_C = 99;
    private const STOP = 106;

    /** @return array<int, int> nilai simbol, termasuk start dan checksum, tanpa stop */
    public static function encode(string $text): array
    {
        if ($text === '' || preg_match('/[^\x20-\x7E]/', $text)) {
            throw new \InvalidArgumentException('Barcode hanya mendukung karakter ASCII yang tercetak.');
        }

        $symbols = [];

        if (preg_match('/^\d{4,}$/', $text) && strlen($text) % 2 === 0) {
            $symbols[] = self::START_C;

            foreach (str_split($text, 2) as $pair) {
                $symbols[] = (int) $pair;
            }
        } else {
            $symbols[] = self::START_B;

            foreach (str_split($text) as $ch) {
                $symbols[] = ord($ch) - 32;
            }
        }

        $sum = $symbols[0];

        foreach (array_slice($symbols, 1) as $i => $v) {
            $sum += $v * ($i + 1);
        }

        $symbols[] = $sum % 103;

        return $symbols;
    }

    public static function svg(string $text, int $module = 2, int $height = 60): string
    {
        $symbols = self::encode($text);
        $symbols[] = self::STOP;
        $x = 10 * $module; // zona hening
        $bars = '';

        foreach ($symbols as $s) {
            $isBar = true;

            foreach (str_split(self::PATTERNS[$s]) as $w) {
                $width = (int) $w * $module;

                if ($isBar) {
                    $bars .= "<rect x=\"{$x}\" y=\"0\" width=\"{$width}\" height=\"{$height}\"/>";
                }

                $x += $width;
                $isBar = ! $isBar;
            }
        }

        $total = $x + 10 * $module;

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$total} {$height}\" width=\"{$total}\" height=\"{$height}\" fill=\"#000\" shape-rendering=\"crispEdges\">{$bars}</svg>";
    }
}
