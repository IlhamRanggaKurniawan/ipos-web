<?php

namespace App\Providers;

use App\Support\Audit\AuthAuditSubscriber;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Blueprint::macro('tenant', function () {
            $this->foreignId('company_id')->constrained('companies')->restrictOnDelete();
        });

        Blueprint::macro('auditStamps', function () {
            $this->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $this->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $this->timestamps();
            $this->softDeletes();
        });

        Password::defaults(fn () => Password::min(8));

        Gate::before(fn ($user) => $user->hasRole('Administrator') ? true : null);

        Event::subscribe(AuthAuditSubscriber::class);
    }
}