<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Actions\PostCashTransaction;
use App\Domain\Accounting\Models\CashTransaction;
use App\Domain\Accounting\PostableAccounts;
use App\Domain\Accounting\Models\Account;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CashTransactionController extends Controller
{
    private const TYPES = [
        'in' => ['label' => 'Kas Masuk', 'slug' => 'cash-in'],
        'out' => ['label' => 'Kas Keluar', 'slug' => 'cash-out'],
        'transfer' => ['label' => 'Transfer Kas', 'slug' => 'cash-transfer'],
    ];

    public function __construct(private PostCashTransaction $action) {}

    public function index(Request $request, string $type): Response
    {
        $cfg = $this->config($type);
        Gate::authorize('accounting.cash_transaction.view');

        $search = trim((string) $request->query('search', ''));

        $rows = CashTransaction::query()->with(['accountFrom:id,code,name', 'accountTo:id,code,name'])
            ->where('type', $type)
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('number', 'ilike', "%{$search}%")->orWhere('memo', 'ilike', "%{$search}%")
            ))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (CashTransaction $t) => [
                'id' => $t->id,
                'cells' => [
                    $t->number,
                    $t->date->toDateString(),
                    $t->accountFrom ? "{$t->accountFrom->code} - {$t->accountFrom->name}" : null,
                    $t->accountTo ? "{$t->accountTo->code} - {$t->accountTo->name}" : null,
                    Decimal::money($t->amount),
                    $t->memo,
                ],
            ]);

        return Inertia::render('Sales/Documents/Index', [
            'heading' => 'Akuntansi',
            'title' => $cfg['label'],
            'active' => $cfg['slug'],
            'entities' => AccountingMenu::tabs(),
            'columns' => [
                ['label' => 'Nomor'], ['label' => 'Tanggal'], ['label' => 'Dari akun (kredit)'], ['label' => 'Ke akun (debit)'],
                ['label' => 'Jumlah', 'right' => true], ['label' => 'Keterangan'],
            ],
            'rows' => $rows,
            'filters' => ['search' => $search],
            'searchPlaceholder' => 'Nomor atau keterangan',
            'urls' => [
                'index' => route('accounting.cash.index', $type),
                'create' => route('accounting.cash.create', $type),
                'edit' => route('accounting.cash.edit', [$type, 0]),
                'destroy' => route('accounting.cash.destroy', [$type, 0]),
            ],
            'cancelText' => 'Batalkan transaksi kas ini? Jurnalnya akan dibalik.',
            'can' => [
                'create' => Gate::allows('accounting.cash_transaction.create'),
                'update' => Gate::allows('accounting.cash_transaction.update'),
                'delete' => Gate::allows('accounting.cash_transaction.delete'),
            ],
        ]);
    }

    public function create(string $type): Response
    {
        $this->config($type);
        Gate::authorize('accounting.cash_transaction.create');

        return $this->form($type, null);
    }

    public function edit(string $type, int $id): Response
    {
        $this->config($type);
        Gate::authorize('accounting.cash_transaction.update');

        $t = CashTransaction::query()->where('type', $type)->findOrFail($id);

        return $this->form($type, [
            'id' => $t->id,
            'number' => $t->number,
            'date' => $t->date->toDateString(),
            'account_from' => (string) $t->account_from,
            'account_to' => (string) $t->account_to,
            'amount' => Decimal::trim($t->amount),
            'memo' => $t->memo ?? '',
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $cfg = $this->config($type);
        Gate::authorize('accounting.cash_transaction.create');

        $this->action->handle($type, $request->validate($this->rules()));

        return redirect()->route('accounting.cash.index', $type)->with('success', $cfg['label'].' disimpan.');
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $cfg = $this->config($type);
        Gate::authorize('accounting.cash_transaction.update');

        $doc = CashTransaction::query()->where('type', $type)->findOrFail($id);
        $this->action->handle($type, $request->validate($this->rules()), $doc);

        return redirect()->route('accounting.cash.index', $type)->with('success', $cfg['label'].' diperbarui.');
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $cfg = $this->config($type);
        Gate::authorize('accounting.cash_transaction.delete');

        $this->action->cancel(CashTransaction::query()->where('type', $type)->findOrFail($id));

        return back()->with('success', $cfg['label'].' dibatalkan.');
    }

    private function config(string $type): array
    {
        return self::TYPES[$type] ?? abort(404);
    }

    private function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'account_from' => ['required', TenantRule::exists('accounts')],
            'account_to' => ['required', TenantRule::exists('accounts')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'memo' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function form(string $type, ?array $doc): Response
    {
        return Inertia::render('Accounting/Cash/Form', [
            'type' => $type,
            'label' => self::TYPES[$type]['label'],
            'slug' => self::TYPES[$type]['slug'],
            'doc' => $doc,
            'cashAccounts' => Account::query()->where('is_cash', true)->orderBy('code')->get(['id', 'code', 'name']),
            'counterAccounts' => PostableAccounts::forManual(false)->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name])->values(),
            'entities' => AccountingMenu::tabs(),
        ]);
    }
}