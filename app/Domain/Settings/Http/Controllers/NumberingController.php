<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Master\Models\Department;
use App\Domain\Settings\Actions\DeleteNumberSequence;
use App\Domain\Settings\Actions\SaveNumberSequence;
use App\Domain\Settings\DocumentTypes;
use App\Domain\Settings\Models\NumberSequence;
use App\Domain\Settings\NumberFormat;
use App\Domain\Settings\SettingsMenu;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NumberingController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('settings.numbering.view');

        $departments = Department::query()->orderBy('code')->get(['id', 'code', 'name']);
        $codes = $departments->pluck('code', 'id');

        $rows = NumberSequence::query()
            ->orderBy('doc_type')->orderByRaw('department_id nulls first')->get()
            ->map(function (NumberSequence $s) use ($codes) {
                $code = $s->department_id ? ($codes[$s->department_id] ?? null) : null;

                return [
                    'id' => $s->id,
                    'doc_type' => $s->doc_type,
                    'label' => DocumentTypes::label($s->doc_type),
                    'department_id' => $s->department_id,
                    'department' => $s->department_id ? ($code ?? '-') : 'Semua departemen',
                    'format' => $s->format,
                    'digits' => $s->digits,
                    'last_number' => $s->last_number,
                    'preview' => NumberFormat::render($s->format, $s->digits, $s->last_number + 1, $code, now()),
                ];
            })->all();

        return Inertia::render('Settings/Numbering/Index', [
            'entities' => SettingsMenu::tabs(),
            'rows' => $rows,
            'departments' => $departments,
            'docTypes' => DocumentTypes::options(),
            'tokens' => NumberFormat::TOKENS,
            'can' => [
                'create' => Gate::allows('settings.numbering.create'),
                'update' => Gate::allows('settings.numbering.update'),
                'delete' => Gate::allows('settings.numbering.delete'),
            ],
        ]);
    }

    public function store(Request $request, SaveNumberSequence $action): RedirectResponse
    {
        Gate::authorize('settings.numbering.create');

        $data = $request->validate([
            'doc_type' => ['required', Rule::in(DocumentTypes::keys())],
            'department_id' => ['required', TenantRule::exists('departments')],
            ...$this->commonRules(),
        ]);

        $action->handle($data);

        return back()->with('success', 'Penghitung disimpan.');
    }

    public function update(Request $request, int $id, SaveNumberSequence $action): RedirectResponse
    {
        Gate::authorize('settings.numbering.update');

        $sequence = NumberSequence::query()->findOrFail($id);
        $action->handle($request->validate($this->commonRules()), $sequence);

        return back()->with('success', 'Penomoran diperbarui.');
    }

    public function destroy(int $id, DeleteNumberSequence $action): RedirectResponse
    {
        Gate::authorize('settings.numbering.delete');

        $action->handle(NumberSequence::query()->findOrFail($id));

        return back()->with('success', 'Penghitung dihapus.');
    }

    private function commonRules(): array
    {
        return [
            'format' => ['required', 'string', 'max:100'],
            'digits' => ['required', 'integer', 'between:1,12'],
            'last_number' => ['required', 'integer', 'min:0', 'max:999999999999'],
        ];
    }
}