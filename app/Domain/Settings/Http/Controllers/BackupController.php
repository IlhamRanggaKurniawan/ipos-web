<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Settings\Backup\BackupCompany;
use App\Domain\Settings\Backup\RestoreCompany;
use App\Domain\Settings\SettingsMenu;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('settings.backup.view');

        return Inertia::render('Settings/Backup/Index', [
            'entities' => SettingsMenu::tabs(),
            'can' => ['restore' => Gate::allows('settings.backup.update')],
        ]);
    }

    public function download(BackupCompany $backup): StreamedResponse
    {
        Gate::authorize('settings.backup.view');

        $companyId = (int) CurrentCompany::id();
        $name = Str::slug(auth()->user()->company?->name ?? 'perusahaan').'-backup-'.now()->format('Ymd-His').'.json';

        return response()->streamDownload(fn () => $backup->stream($companyId), $name, ['Content-Type' => 'application/json']);
    }

    public function restore(Request $request, RestoreCompany $restore): RedirectResponse
    {
        Gate::authorize('settings.backup.update');

        $request->validate([
            'file' => ['required', 'file', 'max:102400'],
            'confirm' => ['required', 'in:PULIHKAN'],
        ], ['confirm.in' => 'Ketik PULIHKAN untuk mengonfirmasi.']);

        $counts = $restore->handle((int) CurrentCompany::id(), (string) file_get_contents($request->file('file')->getRealPath()), auth()->id(), $request->ip());

        return back()->with('success', 'Data dipulihkan ('.array_sum($counts).' baris).');
    }
}
