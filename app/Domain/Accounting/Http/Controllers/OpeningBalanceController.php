<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Actions\SaveOpeningBalances;
use App\Domain\Accounting\Models\AccountSetting;
use App\Domain\Accounting\Models\OpeningBalance;
use App\Domain\Accounting\PostableAccounts;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OpeningBalanceController extends Controller
{
    public function __construct(private SaveOpeningBalances $action) {}

    public function edit(): Response
    {
        Gate::authorize('accounting.opening_balance.view');

        $saved = OpeningBalance::query()->get()->keyBy('account_id');
        $equityId = AccountSetting::idFor('opening_equity');

        return Inertia::render('Accounting/OpeningBalances/Edit', [
            'asOf' => $saved->first()?->as_of->toDateString() ?? now()->startOfYear()->subDay()->toDateString(),
            'accounts' => PostableAccounts::forManual()->where('id', '<>', $equityId)->map(fn ($a) => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'debit' => $saved->has($a->id) ? Decimal::trim($saved[$a->id]->debit) : '',
                'credit' => $saved->has($a->id) ? Decimal::trim($saved[$a->id]->credit) : '',
            ])->values(),
            'equity' => \App\Domain\Accounting\Models\Account::query()->find($equityId, ['code', 'name']),
            'can' => ['save' => Gate::allows('accounting.opening_balance.update')],
            'entities' => AccountingMenu::tabs(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('accounting.opening_balance.update');

        $data = $request->validate([
            'as_of' => ['required', 'date'],
            'lines' => ['present', 'array', 'max:1000'],
            'lines.*.account_id' => ['required', TenantRule::exists('accounts')],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ]);

        $this->action->handle($data);

        return back()->with('success', 'Saldo awal akun disimpan.');
    }
}
