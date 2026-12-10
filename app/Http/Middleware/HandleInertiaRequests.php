<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
            ],
            'nav' => fn () => $request->user() ? [
                'master' => Gate::allows('master.item.view'),
                'accounting' => Gate::allows('accounting.account.view'),
                'settings' => Gate::any(['settings.company.view', 'settings.general.view', 'settings.numbering.view']),
                'inventory' => Gate::any([
                    'inventory.stock_position.view', 'inventory.opening_stock.view', 'inventory.adjustment_in.view',
                    'inventory.adjustment_out.view', 'inventory.opname.view', 'inventory.transfer.view',
                    'master.stock_card.view', 'inventory.stock_minimum.view', 'inventory.stock_mutation.view',
                ]),
                'purchasing' => Gate::any(['purchasing.purchase.view', 'purchasing.purchase_return.view']),
            ] : null,
        ];
    }
}
