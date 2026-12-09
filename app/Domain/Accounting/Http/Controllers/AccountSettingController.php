<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingDefaults;
use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountSetting;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountSettingController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('accounting.account_setting.view');

        $current = AccountSetting::query()->pluck('account_id', 'key');

        return Inertia::render('Accounting/AccountSettings/Index', [
            'entities' => AccountingMenu::tabs(),
            'settings' => collect(AccountingDefaults::SETTINGS)->map(fn ($d, $key) => [
                'key' => $key,
                'label' => $d[0],
                'types' => $d[2],
                'cash_only' => $d[3],
                'account_id' => (string) ($current[$key] ?? ''),
            ])->values()->all(),
            'accounts' => Account::query()->orderBy('code')->get(['id', 'code', 'name', 'type', 'is_cash']),
            'can' => ['update' => Gate::allows('accounting.account_setting.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('accounting.account_setting.update');

        $rules = ['settings' => ['required', 'array']];
        foreach (array_keys(AccountingDefaults::SETTINGS) as $key) {
            $rules["settings.{$key}"] = ['required', TenantRule::exists('accounts')];
        }

        $data = $request->validate($rules);
        $accounts = Account::query()->whereIn('id', array_values($data['settings']))->get()->keyBy('id');

        foreach (AccountingDefaults::SETTINGS as $key => [$label, , $types, $cashOnly]) {
            $account = $accounts[(int) $data['settings'][$key]];

            if (! in_array($account->type, $types, true) || ($cashOnly && ! $account->is_cash)) {
                throw ValidationException::withMessages([
                    "settings.{$key}" => "Akun untuk {$label} harus bertipe ".implode('/', $types).($cashOnly ? ' dan ditandai akun kas/bank.' : '.'),
                ]);
            }
        }

        DB::transaction(function () use ($data) {
            foreach ($data['settings'] as $key => $accountId) {
                AccountSetting::query()->updateOrCreate(['key' => $key], ['account_id' => (int) $accountId]);
            }
        });

        return back()->with('success', 'Setting perkiraan disimpan.');
    }
}