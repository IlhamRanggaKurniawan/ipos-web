<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Actions\SaveAccount;
use App\Domain\Accounting\Models\Account;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('accounting.account.view');

        $search = trim((string) $request->query('search', ''));

        $rows = Account::query()
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('code', 'ilike', "%{$search}%")->orWhere('name', 'ilike', "%{$search}%")
            ))
            ->orderBy('code')->paginate(50)->withQueryString()
            ->through(fn (Account $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'type' => $a->type,
                'normal_balance' => $a->normal_balance,
                'parent_id' => $a->parent_id,
                'is_cash' => $a->is_cash,
            ]);

        return Inertia::render('Master/Crud/Index', [
            'entity' => 'accounts',
            'heading' => 'Akuntansi',
            'title' => 'Akun',
            'entities' => AccountingMenu::tabs(),
            'fields' => $this->fields(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'urls' => [
                'index' => route('accounting.accounts.index'),
                'store' => route('accounting.accounts.store'),
                'item' => route('accounting.accounts.update', 0),
            ],
            'can' => [
                'create' => Gate::allows('accounting.account.create'),
                'update' => Gate::allows('accounting.account.update'),
                'delete' => Gate::allows('accounting.account.delete'),
            ],
        ]);
    }

    public function store(Request $request, SaveAccount $action): RedirectResponse
    {
        Gate::authorize('accounting.account.create');

        $action->handle($request->validate($this->rules(null)));

        return back()->with('success', 'Akun disimpan.');
    }

    public function update(Request $request, int $id, SaveAccount $action): RedirectResponse
    {
        Gate::authorize('accounting.account.update');

        $account = Account::query()->findOrFail($id);
        $action->handle($request->validate($this->rules($id)), $account);

        return back()->with('success', 'Akun diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('accounting.account.delete');

        $account = Account::query()->findOrFail($id);

        if ($account->is_system) {
            throw ValidationException::withMessages(['delete' => 'Akun sistem tidak dapat dihapus.']);
        }

        if ($account->isInUse()) {
            throw ValidationException::withMessages(['delete' => 'Akun masih dipakai (punya turunan, jurnal, setting, atau bank) dan tidak dapat dihapus.']);
        }

        $account->delete();

        return back()->with('success', 'Akun dihapus.');
    }

    private function rules(?int $id): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9.\-]+$/', TenantRule::unique('accounts', 'code', $id)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'cogs', 'expense'])],
            'normal_balance' => ['required', Rule::in(['debit', 'credit'])],
            'parent_id' => ['nullable', TenantRule::exists('accounts')],
            'is_cash' => ['boolean'],
        ];
    }

    private function fields(): array
    {
        return [
            ['key' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true, 'list' => true],
            ['key' => 'name', 'label' => 'Nama akun', 'type' => 'text', 'required' => true, 'list' => true],
            ['key' => 'type', 'label' => 'Tipe', 'type' => 'select', 'required' => true, 'list' => true, 'default' => 'asset', 'options' => [
                ['value' => 'asset', 'label' => 'Aset'],
                ['value' => 'liability', 'label' => 'Kewajiban'],
                ['value' => 'equity', 'label' => 'Ekuitas'],
                ['value' => 'revenue', 'label' => 'Pendapatan'],
                ['value' => 'cogs', 'label' => 'Beban pokok'],
                ['value' => 'expense', 'label' => 'Beban'],
            ]],
            ['key' => 'normal_balance', 'label' => 'Saldo normal', 'type' => 'select', 'required' => true, 'list' => true, 'default' => 'debit', 'options' => [
                ['value' => 'debit', 'label' => 'Debit'],
                ['value' => 'credit', 'label' => 'Kredit'],
            ]],
            ['key' => 'parent_id', 'label' => 'Akun induk', 'type' => 'select', 'options' => Account::query()->orderBy('code')->get(['id', 'code', 'name'])
                ->map(fn ($a) => ['value' => $a->id, 'label' => "{$a->code} - {$a->name}"])->all()],
            ['key' => 'is_cash', 'label' => 'Akun kas/bank', 'type' => 'boolean', 'default' => false, 'list' => true],
        ];
    }
}