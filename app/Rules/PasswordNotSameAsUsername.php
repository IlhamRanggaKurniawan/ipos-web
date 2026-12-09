<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class PasswordNotSameAsUsername implements ValidationRule
{
    public function __construct(private ?string $username) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->username !== null && Str::lower((string) $value) === Str::lower($this->username)) {
            $fail('Kata sandi tidak boleh sama dengan username.');
        }
    }
}