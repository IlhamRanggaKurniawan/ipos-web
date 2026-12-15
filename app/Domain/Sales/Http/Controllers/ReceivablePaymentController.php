<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Customer;
use App\Domain\Sales\Actions\PostReceivablePayment;
use App\Domain\Sales\Models\Receivable;
use App\Domain\Sales\Models\ReceivablePayment;
use App\Domain\Sales\Models\ReceivablePaymentAllocation;
use App\Domain\Sales\SalesMenu;
use App\Http\Controllers\Controller;
use App\Support\Decimal;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReceivablePaymentController extends Controller
{
    private const METHODS = ['cash', 'debit', 'credit_card'];

    public function __construct(private PostReceivablePayment $action) {}

    public function index(Request $request): Response
    {
        Gate::authorize('sales.receivable_payment.view');

        $search = trim((string) $request->query('search', ''));

        $rows = ReceivablePayment::query()->with('customer')
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (ReceivablePayment $p) => [
                'id' => $p->id,
                'cells' => [
                    $p->number, $p->date->toDateString(), $p->customer?->name,
                    PaymentMethods::LABELS[$p->payment_method], Decimal::money($p->total),
                ],
            ]);

        return Inertia::render('Sales/Documents/Index', [
            'title' => 'Pembayaran Piutang',
            'active' => 'receipts',
            'entities' => SalesMenu::tabs(),
            'columns' => [
                ['label' => 'Nomor'], ['label' => 'Tanggal'], ['label' => 'Pelanggan'], ['label' => 'Pembayaran'],
                ['label' => 'Total', 'right' => true],
            ],
            'rows' => $rows,
            'filters' => ['search' => $search],
            'searchPlaceholder' => 'Nomor pembayaran',
            'urls' => [
                'index' => route('sales.receipts.index'),
                'create' => route('sales.receipts.create'),
                'edit' => route('sales.receipts.edit', 0),
                'destroy' => route('sales.receipts.destroy', 0),
            ],
            'cancelText' => 'Batalkan pembayaran piutang ini? Piutang akan kembali dan jurnalnya dibalik.',
            'can' => [
                'create' => Gate::allows('sales.receivable_payment.create'),
                'update' => Gate::allows('sales.receivable_payment.update'),
                'delete' => Gate::allows('sales.receivable_payment.delete'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('sales.receivable_payment.create');

        return $this->form(null);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('sales.receivable_payment.update');

        $p = ReceivablePayment::query()->findOrFail($id);

        return $this->form([
            'id' => $p->id,
            'number' => $p->number,
            'date' => $p->date->toDateString(),
            'customer_id' => (string) $p->customer_id,
            'payment_method' => $p->payment_method,
            'bank_id' => (string) ($p->bank_id ?? ''),
            'memo' => $p->memo ?? '',
            'allocations' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('sales.receivable_payment.create');

        $this->action->handle($request->validate($this->rules()));

        return redirect()->route('sales.receipts.index')->with('success', 'Pembayaran piutang disimpan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('sales.receivable_payment.update');

        $this->action->handle($request->validate($this->rules()), ReceivablePayment::query()->findOrFail($id));

        return redirect()->route('sales.receipts.index')->with('success', 'Pembayaran piutang diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('sales.receivable_payment.delete');

        $this->action->cancel(ReceivablePayment::query()->findOrFail($id));

        return back()->with('success', 'Pembayaran piutang dibatalkan.');
    }

    /** Piutang beredar sebuah pelanggan, urut jatuh tempo. Saat mengubah pembayaran, alokasinya ikut dihitung sebagai sisa. */
    public function receivables(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['sales.receivable_payment.create', 'sales.receivable_payment.update']), 403);

        $data = $request->validate([
            'customer_id' => ['required', TenantRule::exists('customers')],
            'payment_id' => ['nullable', 'integer'],
        ]);

        $own = ! empty($data['payment_id'])
            ? ReceivablePaymentAllocation::query()->where('payment_id', $data['payment_id'])->pluck('amount', 'receivable_id')
            : collect();

        $rows = Receivable::query()
            ->leftJoin('sales', 'sales.id', '=', 'receivables.sale_id')
            ->leftJoin('opening_receivables', 'opening_receivables.id', '=', 'receivables.opening_receivable_id')
            ->where('receivables.customer_id', $data['customer_id'])
            ->orderBy('receivables.due_date')->orderBy('receivables.id')
            ->select('receivables.*')
            ->selectRaw('COALESCE(sales.number, opening_receivables.number) AS sale_number')
            ->selectRaw('COALESCE(sales.date, opening_receivables.date) AS sale_date')
            ->get()
            ->map(function (Receivable $r) use ($own) {
                $outstanding = bcadd($r->outstanding(), (string) $own->get($r->id, '0'), 2);

                if (bccomp($outstanding, '0', 2) <= 0) {
                    return null;
                }

                return [
                    'receivable_id' => (string) $r->id,
                    'label' => $r->sale_number,
                    'sale_date' => substr((string) $r->sale_date, 0, 10),
                    'due_date' => $r->due_date->toDateString(),
                    'outstanding' => $outstanding,
                    'amount' => $own->has($r->id) ? Decimal::trim((string) $own->get($r->id)) : '',
                ];
            })->filter()->values();

        return response()->json($rows->all());
    }

    private function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'customer_id' => ['required', TenantRule::exists('customers')],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'bank_id' => ['nullable', 'required_if:payment_method,debit,credit_card', TenantRule::exists('banks')],
            'memo' => ['nullable', 'string', 'max:500'],
            'allocations' => ['required', 'array', 'min:1', 'max:200'],
            'allocations.*.receivable_id' => ['required', Rule::exists('receivables', 'id')->where('company_id', CurrentCompany::id())],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ];
    }

    private function form(?array $doc): Response
    {
        return Inertia::render('Sales/Payments/Form', [
            'doc' => $doc,
            'customers' => Customer::query()->orderBy('name')->limit(1000)->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'methods' => array_values(array_filter(PaymentMethods::options(), fn ($m) => $m['value'] !== 'credit')),
            'entities' => SalesMenu::tabs(),
        ]);
    }
}