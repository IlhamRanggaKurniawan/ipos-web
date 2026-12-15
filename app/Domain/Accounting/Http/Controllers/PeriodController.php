<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\AccountingMenu;
use App\Domain\Accounting\Actions\ClosePeriod;
use App\Domain\Accounting\Actions\ReopenPeriod;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PeriodController extends Controller
{
    public function __construct(private ClosePeriod $close, private ReopenPeriod $reopen) {}

    public function index(): Response
    {
        Gate::authorize('process.period.view');

        $periods = AccountingPeriod::query()->withCount('balances')->orderByDesc('period_end')->limit(60)->get();
        $latest = $periods->first();
        $next = $latest ? $latest->period_end->copy()->addDay() : null;

        return Inertia::render('Accounting/Periods/Index', [
            'entities' => AccountingMenu::tabs(),
            'periods' => $periods->map(fn (AccountingPeriod $p) => [
                'id' => $p->id,
                'label' => Carbon::create($p->year, $p->month, 1)->translatedFormat('F Y'),
                'closed_at' => $p->closed_at->format('Y-m-d H:i'),
                'year_closed' => $p->year_closed,
                'accounts' => $p->balances_count,
                'can_reopen' => $p->id === $latest->id,
            ])->values(),
            'next' => $next ? ['year' => $next->year, 'month' => $next->month, 'label' => $next->translatedFormat('F Y')] : null,
            'can' => [
                'close' => Gate::allows('process.period.create'),
                'reopen' => Gate::allows('process.period.delete'),
            ],
        ]);
    }

    public function close(Request $request): RedirectResponse
    {
        Gate::authorize('process.period.create');

        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'close_year' => ['nullable', 'boolean'],
        ]);

        $this->close->handle((int) $data['year'], (int) $data['month'], (bool) ($data['close_year'] ?? false));

        return back()->with('success', 'Periode ditutup.');
    }

    public function reopen(int $id): RedirectResponse
    {
        Gate::authorize('process.period.delete');

        $this->reopen->handle(AccountingPeriod::query()->findOrFail($id));

        return back()->with('success', 'Periode dibuka kembali.');
    }
}
