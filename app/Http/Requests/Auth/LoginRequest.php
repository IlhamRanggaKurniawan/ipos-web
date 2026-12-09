<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $login = Str::lower(trim((string) $this->input('login')));
        $user = User::query()->where('email', $login)->orWhere('username', $login)->first();

        if (! $user || ! Hash::check((string) $this->input('password'), $user->password)) {
            $this->failLogin($user, $login, 'invalid_credentials', trans('auth.failed'));
        }

        if ($user->status !== 'active' || $user->company?->status !== 'active') {
            $this->failLogin($user, $login, 'inactive', 'Akun atau perusahaan tidak aktif.');
        }

        Auth::login($user, $this->boolean('remember'));
        RateLimiter::clear($this->throttleKey());
    }

    private function failLogin(?User $user, string $login, string $reason, string $message): never
    {
        RateLimiter::hit($this->throttleKey());

        if ($user) {
            event(new Failed('web', $user, ['login' => $login, 'reason' => $reason]));
        }

        throw ValidationException::withMessages(['login' => $message]);
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower((string) $this->input('login')).'|'.$this->ip());
    }
}