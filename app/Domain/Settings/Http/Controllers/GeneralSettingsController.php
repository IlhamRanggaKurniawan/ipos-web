<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Master\Models\Customer;
use App\Domain\Settings\Actions\SaveGeneralSettings;
use App\Domain\Settings\GeneralSettings;
use App\Domain\Settings\SettingsMenu;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GeneralSettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('settings.general.view');

        return Inertia::render('Settings/General/Edit', [
            'entities' => SettingsMenu::tabs(),
            'settings' => [
                'decimal_digits' => (string) GeneralSettings::decimalDigits(),
                'default_due_days' => (string) GeneralSettings::defaultDueDays(),
                'default_customer_id' => (string) (GeneralSettings::defaultCustomerId() ?? ''),
            ],
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'can' => ['update' => Gate::allows('settings.general.update')],
        ]);
    }

    public function update(Request $request, SaveGeneralSettings $action): RedirectResponse
    {
        Gate::authorize('settings.general.update');

        $data = $request->validate([
            'decimal_digits' => ['required', 'integer', 'between:0,3'],
            'default_due_days' => ['required', 'integer', 'between:0,100'],
            'default_customer_id' => ['required', TenantRule::exists('customers', 'id', ['is_active' => true])],
        ]);

        $action->handle($data);

        return back()->with('success', 'Pengaturan umum disimpan.');
    }
}