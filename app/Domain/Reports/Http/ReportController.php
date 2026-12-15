<?php

namespace App\Domain\Reports\Http;

use App\Domain\Reports\ReportExport;
use App\Domain\Reports\ReportRegistry;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function index(): Response
    {
        $groups = ReportRegistry::visible();
        abort_if($groups === [], 403);

        return Inertia::render('Reports/Index', ['groups' => $groups]);
    }

    public function show(Request $request, string $slug)
    {
        $def = ReportRegistry::find($slug) ?? abort(404);
        Gate::authorize(ReportRegistry::permission($slug));

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'as_of' => ['nullable', 'date'],
            'format' => ['nullable', 'in:pdf,xlsx,print'],
        ]);

        $filters = array_merge(ReportRegistry::defaults($def), array_filter($request->only(array_column($def['filters'], 'key')), fn ($v) => $v !== null && $v !== ''));
        $result = $def['run']($filters);
        $company = $request->user()->company?->name;
        $subtitle = $this->subtitle($def, $filters);
        $file = Str::slug($def['title']).'-'.now()->format('Ymd');

        switch ($request->query('format')) {
            case 'xlsx':
                return Excel::download(new ReportExport($result), "{$file}.xlsx");
            case 'pdf':
                return Pdf::loadView('reports.export', $this->viewData($def, $result, $company, $subtitle, false))
                    ->setPaper('a4', count($result->columns) > 6 ? 'landscape' : 'portrait')->download("{$file}.pdf");
            case 'print':
                return response()->view('reports.export', $this->viewData($def, $result, $company, $subtitle, true));
        }

        return Inertia::render('Reports/Show', [
            'slug' => $slug,
            'title' => $def['title'],
            'filters' => array_map(fn ($f) => $f + ['options' => $f['type'] === 'select' ? ReportRegistry::options($f) : null], $def['filters']),
            'values' => $filters,
            'columns' => $result->columns,
            'rows' => $result->display(),
            'totals' => $result->displayTotals(),
            'notice' => $result->notice,
            'subtitle' => $subtitle,
            'groups' => ReportRegistry::visible(),
        ]);
    }

    private function viewData(array $def, $result, ?string $company, string $subtitle, bool $print): array
    {
        return [
            'title' => $def['title'], 'company' => $company, 'subtitle' => $subtitle, 'columns' => $result->columns,
            'rows' => $result->display(), 'totals' => $result->displayTotals(), 'notice' => $result->notice, 'print' => $print,
            'printedAt' => now()->format('d-m-Y H:i'),
        ];
    }

    private function subtitle(array $def, array $f): string
    {
        $parts = [];

        foreach ($def['filters'] as $filter) {
            if ($filter['type'] === 'date' && ! empty($f[$filter['key']])) {
                $parts[] = $filter['label'].' '.$f[$filter['key']];
            }
        }

        return implode(' | ', $parts);
    }
}
