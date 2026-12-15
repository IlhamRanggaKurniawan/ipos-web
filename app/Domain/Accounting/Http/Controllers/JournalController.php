<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Actions\PostManualJournal;
use App\Domain\Accounting\Actions\ReverseJournal;
use App\Domain\Accounting\JournalSources;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\PostableAccounts;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class JournalController extends Controller
{
    public function __construct(private PostManualJournal $manual, private ReverseJournal $reverse) {}

    public function index(Request $request): Response
    {
        Gate::authorize('accounting.journal.view');

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'source' => ['nullable', Rule::in(['manual', 'auto'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        $source = $data['source'] ?? '';
        $search = trim((string) ($data['search'] ?? ''));

        $rows = Journal::query()->withSum('lines', 'debit')
            ->whereBetween('date', [$from, $to])
            ->when($source === 'manual', fn ($q) => $q->where('is_manual', true))
            ->when($source === 'auto', fn ($q) => $q->where('is_manual', false))
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('number', 'ilike', "%{$search}%")->orWhere('memo', 'ilike', "%{$search}%")
            ))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (Journal $j) => [
                'id' => $j->id,
                'number' => $j->number,
                'date' => $j->date->toDateString(),
                'source' => JournalSources::label($j->source_type),
                'memo' => $j->memo,
                'total' => Decimal::round((string) $j->lines_sum_debit, 2),
                'reversed' => $j->reversed_by !== null,
                'reversal' => $j->reversal_of_id !== null,
                'can_reverse' => $j->is_manual && $j->reversed_by === null && $j->reversal_of_id === null,
            ]);

        return Inertia::render('Accounting/Journals/Index', [
            'entities' => AccountingMenu::tabs(),
            'rows' => $rows,
            'filters' => ['from' => $from, 'to' => $to, 'source' => $source, 'search' => $search],
            'can' => [
                'create' => Gate::allows('accounting.journal.create'),
                'reverse' => Gate::allows('accounting.journal.delete'),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        Gate::authorize('accounting.journal.view');

        $j = Journal::query()->with('lines.account:id,code,name')->findOrFail($id);

        return response()->json([
            'number' => $j->number,
            'date' => $j->date->toDateString(),
            'source' => JournalSources::label($j->source_type),
            'memo' => $j->memo,
            'lines' => $j->lines->map(fn ($l) => [
                'account' => $l->account ? "{$l->account->code} - {$l->account->name}" : '-',
                'debit' => $l->debit,
                'credit' => $l->credit,
                'memo' => $l->memo,
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('accounting.journal.create');

        return Inertia::render('Accounting/Journals/Form', [
            'entities' => AccountingMenu::tabs(),
            'accounts' => PostableAccounts::forManual()->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('accounting.journal.create');

        $data = $request->validate([
            'date' => ['required', 'date'],
            'memo' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.account_id' => ['required', TenantRule::exists('accounts')],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.memo' => ['nullable', 'string', 'max:200'],
        ]);

        $this->manual->handle($data);

        return redirect()->route('accounting.journals.index')->with('success', 'Jurnal manual disimpan.');
    }

    public function reverse(int $id): RedirectResponse
    {
        Gate::authorize('accounting.journal.delete');

        $journal = Journal::query()->findOrFail($id);

        if (! $journal->is_manual) {
            throw ValidationException::withMessages([
                'journal' => 'Hanya jurnal manual yang dapat dibalik dari sini; jurnal otomatis dibalik lewat dokumen sumbernya.',
            ]);
        }

        DB::transaction(fn () => $this->reverse->handle($journal));

        return back()->with('success', 'Jurnal dibalik.');
    }
}