<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Settings\Actions\SaveCompanyProfile;
use App\Domain\Settings\Models\Company;
use App\Domain\Settings\SettingsMenu;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CompanyProfileController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('settings.company.view');

        $company = Company::query()->findOrFail(CurrentCompany::id()); // perusahaan dari sesi, bukan dari request

        return Inertia::render('Settings/Company/Edit', [
            'entities' => SettingsMenu::tabs(),
            'company' => [
                'name' => $company->name,
                'address' => $company->address ?? '',
                'phone' => $company->phone ?? '',
            ],
            'can' => ['update' => Gate::allows('settings.company.update')],
        ]);
    }

    public function update(Request $request, SaveCompanyProfile $action): RedirectResponse
    {
        Gate::authorize('settings.company.update');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        $action->handle(Company::query()->findOrFail(CurrentCompany::id()), $data);

        return back()->with('success', 'Data perusahaan disimpan.');
    }
}