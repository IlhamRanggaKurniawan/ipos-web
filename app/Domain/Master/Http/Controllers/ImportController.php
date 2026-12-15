<?php

namespace App\Domain\Master\Http\Controllers;

use App\Domain\Master\Import\MasterImport;
use App\Domain\Master\MasterEntities;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function __construct(private MasterImport $import) {}

    public function index(): Response
    {
        $kinds = collect(MasterImport::kinds())->filter(fn ($k) => Gate::allows($k['permission']))
            ->map(fn ($k, $slug) => ['slug' => $slug, 'title' => $k['title'], 'columns' => $k['columns'], 'help' => $k['help']])->values();

        abort_if($kinds->isEmpty(), 403);

        return Inertia::render('Master/Import', ['entities' => MasterEntities::tabs(), 'kinds' => $kinds, 'max_rows' => MasterImport::MAX_ROWS]);
    }

    public function template(string $kind): StreamedResponse
    {
        $this->authorizeKind($kind);
        $writer = $this->import->template($kind);

        return response()->streamDownload(fn () => $writer->save('php://output'), "templat-{$kind}.xlsx");
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $this->authorizeKind($kind);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx'], 'create_master' => ['nullable', 'boolean']], ['file.mimes' => 'Berkas harus .xlsx.', 'file.max' => 'Berkas maksimal 5 MB.']);

        $result = $this->import->handle($kind, $request->file('file')->getRealPath(), $request->boolean('create_master'));

        if ($result['errors']) {
            return back()->with('import_errors', array_slice($result['errors'], 0, 200))->with('import_error_total', count($result['errors']));
        }

        return back()->with('success', "{$result['imported']} baris berhasil diimpor.");
    }

    private function authorizeKind(string $kind): void
    {
        abort_unless(isset(MasterImport::kinds()[$kind]), 404);
        Gate::authorize(MasterImport::kinds()[$kind]['permission']);
    }
}
