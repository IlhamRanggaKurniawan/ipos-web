<?php

namespace App\Support\Escpos;

/** Pembuat perintah ESC/POS (printer struk termal). Hanya ASCII; karakter lain ditransliterasi atau diganti "?". */
final class Escpos
{
    private string $buf = '';

    public function __construct(private int $cols = 32)
    {
        $this->cols = max(20, min(64, $cols));
        $this->buf = "\x1B@"; // reset
    }

    public static function ascii(string $s): string
    {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        $t = $t === false ? $s : $t;

        return preg_replace('/[^\x20-\x7E]/', '?', $t) ?? '';
    }

    public function cols(): int
    {
        return $this->cols;
    }

    public function align(string $a): self
    {
        $this->buf .= "\x1Ba".chr(['left' => 0, 'center' => 1, 'right' => 2][$a] ?? 0);

        return $this;
    }

    public function bold(bool $on): self
    {
        $this->buf .= "\x1BE".chr($on ? 1 : 0);

        return $this;
    }

    /** Ukuran karakter: 1 = normal, 2 = dua kali tinggi dan lebar. */
    public function size(int $n): self
    {
        $n = max(1, min(2, $n));
        $this->buf .= "\x1D!".chr(($n - 1) * 17);

        return $this;
    }

    public function line(string $text = ''): self
    {
        $this->buf .= self::ascii($text)."\n";

        return $this;
    }

    public function rule(string $ch = '-'): self
    {
        return $this->line(str_repeat($ch, $this->cols));
    }

    /** Teks kiri dan kanan dalam satu baris; kiri dipotong bila terlalu panjang. */
    public function pair(string $left, string $right): self
    {
        $left = self::ascii($left);
        $right = self::ascii($right);
        $room = max(1, $this->cols - strlen($right) - 1);

        return $this->line(str_pad(substr($left, 0, $room), $room).' '.$right);
    }

    /** Teks panjang dibungkus per kata sesuai lebar kertas. */
    public function wrap(string $text): self
    {
        foreach (explode("\n", wordwrap(self::ascii($text), $this->cols, "\n", true)) as $l) {
            $this->buf .= $l."\n";
        }

        return $this;
    }

    public function feed(int $n = 3): self
    {
        $this->buf .= str_repeat("\n", $n);

        return $this;
    }

    public function cut(): self
    {
        $this->buf .= "\x1DV\x42\x00"; // potong sebagian setelah umpan

        return $this;
    }

    /** Pulsa laci uang pada konektor pin 2 (ESC p 0 t1 t2). */
    public function drawer(): self
    {
        $this->buf .= "\x1Bp\x00\x19\xFA";

        return $this;
    }

    public function bytes(): string
    {
        return $this->buf;
    }
}
