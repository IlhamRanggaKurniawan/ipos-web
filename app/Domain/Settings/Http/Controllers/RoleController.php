<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Settings\Actions\PermissionRegistry;
use App\Domain\Settings\Actions\SaveRolePermissions;
use App\Domain\Settings\SettingsMenu;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    private const MODULES = [
        'master' => 'Master Data', 'settings' => 'Pengaturan', 'accounting' => 'Akuntansi', 'inventory' => 'Persediaan',
        'purchasing' => 'Pembelian', 'sales' => 'Penjualan', 'process' => 'Proses Data', 'report' => 'Laporan',
    ];

    public function __construct(private SaveRolePermissions $action) {}

    public function index(): Response
    {
        Gate::authorize('settings.role.view');

        $counts = DB::table('model_has_roles')->where('company_id', CurrentCompany::id())->selectRaw('role_id, count(*) c')->groupBy('role_id')->pluck('c', 'role_id');

        return Inertia::render('Settings/Roles/Index', [
            'entities' => SettingsMenu::tabs(),
            'roles' => Role::query()->where('company_id', CurrentCompany::id())->orderBy('name')->get()->map(fn (Role $r) => [
                'id' => $r->id, 'name' => $r->name, 'builtin' => in_array($r->name, PermissionRegistry::ROLES, true), 'users' => (int) ($counts[$r->id] ?? 0),
            ]),
            'can' => ['create' => Gate::allows('settings.role.create'), 'update' => Gate::allows('settings.role.update'), 'delete' => Gate::allows('settings.role.delete')],
        ]);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('settings.role.view');

        $role = $this->find($id);
        $modules = [];

        foreach (PermissionRegistry::forms() as $module => $forms) {
            $modules[] = [
                'key' => $module,
                'label' => self::MODULES[$module] ?? ucfirst($module),
                'forms' => array_map(fn ($form) => ['key' => $form, 'label' => ucfirst(str_replace('_', ' ', $form))], $forms),
            ];
        }

        return Inertia::render('Settings/Roles/Edit', [
            'entities' => SettingsMenu::tabs(),
            'role' => ['id' => $role->id, 'name' => $role->name, 'locked' => $role->name === 'Administrator'],
            'granted' => $role->permissions()->pluck('name')->all(),
            'modules' => $modules,
            'actions' => PermissionRegistry::ACTIONS,
            'can' => ['update' => Gate::allows('settings.role.update')],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('settings.role.update');

        $data = $request->validate(['permissions' => ['present', 'array'], 'permissions.*' => ['string', 'max:100']]);
        $this->action->handle($this->find($id), $data['permissions']);

        return back()->with('success', 'Hak akses disimpan.');
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('settings.role.create');

        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $role = $this->action->create(trim($data['name']));

        return redirect()->route('settings.roles.edit', $role->id)->with('success', 'Peran dibuat; atur hak aksesnya.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('settings.role.delete');

        $this->action->delete($this->find($id));

        return back()->with('success', 'Peran dihapus.');
    }

    private function find(int $id): Role
    {
        return Role::query()->where('company_id', CurrentCompany::id())->findOrFail($id);
    }
}
