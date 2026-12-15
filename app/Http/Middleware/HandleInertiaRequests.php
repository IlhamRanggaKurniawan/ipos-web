<?php

namespace App\Http\Middleware;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Inventory\InventoryMenu;
use App\Domain\Master\MasterEntities;
use App\Domain\Purchasing\PurchasingMenu;
use App\Domain\Sales\SalesMenu;
use App\Domain\Settings\SettingsMenu;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $company = $request->user()?->company;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'company' => $company ? ['id' => $company->id, 'name' => $company->name] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
                'import_errors' => fn () => $request->session()->get('import_errors'),
                'import_error_total' => fn () => $request->session()->get('import_error_total'),
            ],
            'nav' => fn () => $request->user() ? [
                'master' => MasterEntities::tabs()[0]['href'] ?? null,
                'accounting' => AccountingMenu::tabs()[0]['href'] ?? null,
                'inventory' => InventoryMenu::tabs()[0]['href'] ?? null,
                'purchasing' => PurchasingMenu::tabs()[0]['href'] ?? null,
                'settings' => SettingsMenu::tabs()[0]['href'] ?? null,
                'sales' => SalesMenu::tabs()[0]['href'] ?? null,
                'reports' => \App\Domain\Reports\ReportRegistry::visible() !== [] ? route('reports.index') : null,
            ] : null,
        ];
    }
}
