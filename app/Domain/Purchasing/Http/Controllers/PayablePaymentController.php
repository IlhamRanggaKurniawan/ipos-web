<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Domain\Accounting\PaymentMethods;
use App\Domain\Master\Models\Bank;
use App\Domain\Master\Models\Supplier;
use App\Domain\Purchasing\Actions\PostPayablePayment;
use App\Domain\Purchasing\Models\Payable;
use App\Domain\Purchasing\Models\PayablePayment;
use App\Domain\Purchasing\Models\PayablePaymentAllocation;
use App\Domain\Purchasing\PurchasingMenu;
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

class PayablePaymentController extends Controller
{
    private const METHODS = ['cash', 'debit', 'credit_card'];

    public function __construct(private PostPayablePayment $action) {}

    public function index(Request $request): Response
    {
        Gate::authorize('purchasing.payable_payment.view');

        $search = trim((string) $request->query('search', ''));

        $rows = PayablePayment::query()->with('supplier')
            ->when($search !== '', fn ($q) => $q->where('number', 'ilike', "%{$search}%"))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (PayablePayment $p) => [
                'id' => $p->id,
                'number' => $p->number,
                'date' => $p->date->toDateString(),
                'supplier' => $p->supplier?->name,
                'method' => PaymentMethods::LABELS[$p->payment_method],
                'total' => $p->total,
            ]);

        return Inertia::render('Purchasing/Payments/Index', [
            'entities' => PurchasingMenu::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'can' => [
                'create' => Gate::allows('purchasing.payable_payment.create'),
                'update' => Gate::allows('purchasing.payable_payment.update'),
                'delete' => Gate::allows('purchasing.payable_payment.delete'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('purchasing.payable_payment.create');

        return $this->form(null);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('purchasing.payable_payment.update');

        $p = PayablePayment::query()->findOrFail($id);

        return $this->form([
            'id' => $p->id,
            'number' => $p->number,
            'date' => $p->date->toDateString(),
            'supplier_id' => (string) $p->supplier_id,
            'payment_method' => $p->payment_method,
            'bank_id' => (string) ($p->bank_id ?? ''),
            'memo' => $p->memo ?? '',
            'allocations' => [], // diisi dari endpoint payables (menyertakan alokasi pembayaran ini)
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('purchasing.payable_payment.create');

        $this->action->handle($request->validate($this->rules()));

        return redirect()->route('purchasing.payments.index')->with('success', 'Pembayaran hutang disimpan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('purchasing.payable_payment.update');

        $this->action->handle($request->validate($this->rules()), PayablePayment::query()->findOrFail($id));

        return redirect()->route('purchasing.payments.index')->with('success', 'Pembayaran hutang diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('purchasing.payable_payment.delete');

        $this->action->cancel(PayablePayment::query()->findOrFail($id));

        return back()->with('success', 'Pembayaran hutang dibatalkan.');
    }

    /** Hutang beredar sebuah supplier, urut jatuh tempo. Saat mengubah pembayaran, alokasinya ikut dihitung sebagai sisa. */
    public function payables(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['purchasing.payable_payment.create', 'purchasing.payable_payment.update']), 403);

        $data = $request->validate([
            'supplier_id' => ['required', TenantRule::exists('suppliers')],
            'payment_id' => ['nullable', 'integer'],
        ]);

        $own = ! empty($data['payment_id'])
            ? PayablePaymentAllocation::query()->where('payment_id', $data['payment_id'])->pluck('amount', 'payable_id')
            : collect();

        $rows = Payable::query()
            ->leftJoin('purchases', 'purchases.id', '=', 'payables.purchase_id')
            ->leftJoin('opening_payables', 'opening_payables.id', '=', 'payables.opening_payable_id')
            ->where('payables.supplier_id', $data['supplier_id'])
            ->orderBy('payables.due_date')->orderBy('payables.id')
            ->select('payables.*')
            ->selectRaw('COALESCE(purchases.number, opening_payables.number) AS purchase_number')
            ->selectRaw('COALESCE(purchases.date, opening_payables.date) AS purchase_date')
            ->get()
            ->map(function (Payable $p) use ($own) {
                $outstanding = bcadd($p->outstanding(), (string) $own->get($p->id, '0'), 2);

                if (bccomp($outstanding, '0', 2) <= 0) {
                    return null;
                }

                return [
                    'payable_id' => (string) $p->id,
                    'label' => $p->purchase_number,
                    'purchase_date' => substr((string) $p->purchase_date, 0, 10),
                    'due_date' => $p->due_date->toDateString(),
                    'outstanding' => $outstanding,
                    'amount' => $own->has($p->id) ? Decimal::trim((string) $own->get($p->id)) : '',
                ];
            })->filter()->values();

        return response()->json($rows->all());
    }

    private function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'supplier_id' => ['required', TenantRule::exists('suppliers')],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'bank_id' => ['nullable', 'required_if:payment_method,debit,credit_card', TenantRule::exists('banks')],
            'memo' => ['nullable', 'string', 'max:500'],
            'allocations' => ['required', 'array', 'min:1', 'max:200'],
            'allocations.*.payable_id' => ['required', Rule::exists('payables', 'id')->where('company_id', CurrentCompany::id())],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ];
    }

    private function form(?array $doc): Response
    {
        return Inertia::render('Purchasing/Payments/Form', [
            'doc' => $doc,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->orderBy('name')->get(['id', 'name']),
            'methods' => array_values(array_filter(PaymentMethods::options(), fn ($m) => $m['value'] !== 'credit')),
            'entities' => PurchasingMenu::tabs(),
        ]);
    }
}