<?php

namespace App\Support\Audit;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;

class AuthAuditSubscriber
{
    public function login(Login $event): void
    {
        $this->log($event->user, 'login');
        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    public function failed(Failed $event): void
    {
        if ($event->user) {
            $this->log($event->user, 'login_failed', [
                'login' => $event->credentials['login'] ?? null,
                'reason' => $event->credentials['reason'] ?? 'invalid_credentials',
            ]);
        }
    }

    public function logout(Logout $event): void
    {
        if ($event->user) {
            $this->log($event->user, 'logout');
        }
    }

    private function log(Authenticatable $user, string $action, ?array $new = null): void
    {
        AuditLog::create([
            'company_id' => $user->company_id,
            'user_id' => $user->getAuthIdentifier(),
            'table_name' => 'users',
            'record_id' => $user->getAuthIdentifier(),
            'action' => $action,
            'new' => $new,
            'ip_address' => request()?->ip(),
        ]);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Failed::class => 'failed',
            Logout::class => 'logout',
        ];
    }
}