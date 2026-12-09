<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\Setting;
use Illuminate\Support\Facades\DB;

final class SaveGeneralSettings
{
    public function handle(array $data): void
    {
        DB::transaction(function () use ($data) {
            Setting::put('decimal_digits', (string) (int) $data['decimal_digits']);
            Setting::put('default_due_days', (string) (int) $data['default_due_days']);
            Setting::put('default_customer_id', (string) (int) $data['default_customer_id']);
        });
    }
}