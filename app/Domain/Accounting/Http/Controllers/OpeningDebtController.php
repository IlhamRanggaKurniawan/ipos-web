<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Actions\SaveOpeningDebt;
use App\Domain\Accounting\Models\OpeningPayable;
use App\Domain\Accounting\Models\OpeningReceivable;
use App\Domain\Master\Models\Customer;
use App\Domain\Master\Models\Supplier;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Hutang awal ({kind}=payable) dan piutang awal ({kind}=receivable). */
class OpeningDebtController extends Controller
{
    private const KINDS = [
        'payable' => ['label' => 'Hutang Awal', 'slug' => 'opening-payable', 'model' => OpeningPayable::class, 'party' => 'supplier', 'partyLabel' => 'Supplier'],
        'receivable' => ['label' => 'Piutang Awal', 'slug' => 'opening-receivable', 'model' => OpeningReceivable::class, 'party' => 'customer', 'partyLabel' => 'Pelanggan'],
    ];

    public function __construct(private SaveOpeningDebt $action) {}

    public function index(Request $request, string $kind): Response
    {
        $cfg = $this->config($kind);
        Gate::authorize("accounting.opening_{$kind}.view");

        $search = trim((string) $request->query('search', ''));
        $party = $cfg['party'];

        $rows = $cfg['model']::query()->with("{$party}:id,name")->with('ledger')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('number', 'ilike', "%{$search}%")->orWhere('reference', 'ilike', "%{$search}%")
                    ->orWhereHas($party, fn ($p) => $p->where('name', 'ilike', "%{$search}%"))
            ))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn ($d) => [
                'id' => $d->id,
                'cells' => [
                    $d->number,
                    $d->date->toDateString(),
                    $d->{$party}?->name,
                    $d->reference,
                    $d->due_date->toDateString(),
                    Decimal::money($d->amount),
                    Decimal::money($d->ledger?->outstanding() ?? '0'),
                ],
            ]);

        return Inertia::render('Sales/Documents/Index', [
            'heading' => 'Akuntansi',
            'title' => $cfg['label'],
            'active' => $cfg['slug'],
            'entities' => AccountingMenu::tabs(),
            'columns' => [
                ['label' => 'Nomor'], ['label' => 'Tanggal'], ['label' => $cfg['partyLabel']], ['label' => 'Referensi'],
                ['label' => 'Jatuh tempo'], ['label' => 'Jumlah', 'right' => true], ['label' => 'Sisa', 'right' => true],
            ],
            'rows' => $rows,
            'filters' => ['search' => $search],
            'searchPlaceholder' => 'Nomor, referensi, atau nama',
            'urls' => [
                'index' => route('accounting.opening-debts.index', $kind),
                'create' => route('accounting.opening-debts.create', $kind),
                'edit' => route('accounting.opening-debts.edit', [$kind, 0]),
                'destroy' => route('accounting.opening-debts.destroy', [$kind, 0]),
            ],
            'cancelText' => "Hapus {$cfg['label']} ini? Jurnalnya akan dibalik; ditolak bila sudah ada pembayaran.",
            'can' => [
                'create' => Gate::allows("accounting.opening_{$kind}.create"),
                'update' => Gate::allows("accounting.opening_{$kind}.update"),
                'delete' => Gate::allows("accounting.opening_{$kind}.delete"),
            ],
        ]);
    }

    public function create(string $kind): Response
    {
        $this->config($kind);
        Gate::authorize("accounting.opening_{$kind}.create");

        return $this->form($kind, null);
    }

    public function edit(string $kind, int $id): Response
    {
        $cfg = $this->config($kind);
        Gate::authorize("accounting.opening_{$kind}.update");

        $d = $cfg['model']::query()->findOrFail($id);

        return $this->form($kind, [
            'id' => $d->id,
            'number' => $d->number,
            'date' => $d->date->toDateString(),
            'due_date' => $d->due_date->toDateString(),
            'party_id' => (string) $d->{"{$cfg['party']}_id"},
            'reference' => $d->reference ?? '',
            'amount' => Decimal::trim($d->amount),
            'memo' => $d->memo ?? '',
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $cfg = $this->config($kind);
        Gate::authorize("accounting.opening_{$kind}.create");

        $this->action->handle($kind, $this->validated($request, $cfg));

        return redirect()->route('accounting.opening-debts.index', $kind)->with('success', $cfg['label'].' disimpan.');
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        $cfg = $this->config($kind);
        Gate::authorize("accounting.opening_{$kind}.update");

        $this->action->handle($kind, $this->validated($request, $cfg), $cfg['model']::query()->findOrFail($id));

        return redirect()->route('accounting.opening-debts.index', $kind)->with('success', $cfg['label'].' diperbarui.');
    }

    public function destroy(string $kind, int $id): RedirectResponse
    {
        $cfg = $this->config($kind);
        Gate::authorize("accounting.opening_{$kind}.delete");

        $this->action->cancel($kind, $cfg['model']::query()->findOrFail($id));

        return back()->with('success', $cfg['label'].' dihapus.');
    }

    private function config(string $kind): array
    {
        return self::KINDS[$kind] ?? abort(404);
    }

    private function validated(Request $request, array $cfg): array
    {
        $party = $cfg['party'];
        $data = $request->validate([
            'date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:date'],
            'party_id' => ['required', TenantRule::exists("{$party}s")],
            'reference' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'memo' => ['nullable', 'string', 'max:500'],
        ]);

        $data["{$party}_id"] = $data['party_id'];

        return $data;
    }

    private function form(string $kind, ?array $doc): Response
    {
        $cfg = $this->config($kind);
        $parties = $cfg['party'] === 'supplier' ? Supplier::query() : Customer::query();

        return Inertia::render('Accounting/OpeningDebts/Form', [
            'kind' => $kind,
            'label' => $cfg['label'],
            'slug' => $cfg['slug'],
            'partyLabel' => $cfg['partyLabel'],
            'doc' => $doc,
            'parties' => $parties->orderBy('name')->get(['id', 'code', 'name']),
            'entities' => AccountingMenu::tabs(),
        ]);
    }
}
