<?php

namespace App\Domain\Master\Http\Controllers;

use App\Domain\Master\MasterEntities;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MasterEntityController extends Controller
{
    public function index(Request $request, string $entity): Response
    {
        $def = MasterEntities::find($entity);
        $this->authorizeAction($def, 'view');

        $query = $def['model']::query();
        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $query->where(function ($q) use ($def, $search) {
                foreach ($def['search'] as $column) {
                    $q->orWhere($column, 'ilike', '%'.$search.'%');
                }
            });
        }

        $rows = $query->orderBy($def['order'])->paginate(15)->withQueryString()
            ->through(fn (Model $m) => $this->toRow($def, $m));

        return Inertia::render('Master/Crud/Index', [
            'entity' => $entity,
            'title' => $def['title'],
            'entities' => MasterEntities::tabs(),
            'fields' => MasterEntities::fieldsWithOptions($def),
            'rows' => $rows,
            'filters' => ['search' => $search],
            'can' => [
                'create' => Gate::allows("master.{$def['form']}.create"),
                'update' => Gate::allows("master.{$def['form']}.update"),
                'delete' => Gate::allows("master.{$def['form']}.delete"),
            ],
        ]);
    }

    public function store(Request $request, string $entity): RedirectResponse
    {
        $def = MasterEntities::find($entity);
        $this->authorizeAction($def, 'create');

        $data = $request->validate($this->rules($def, null));
        $this->persist($def, new $def['model'](), $data);

        return back()->with('success', 'Data disimpan.');
    }

    public function update(Request $request, string $entity, int $id): RedirectResponse
    {
        $def = MasterEntities::find($entity);
        $this->authorizeAction($def, 'update');

        $record = $def['model']::query()->findOrFail($id); // 404 bila milik perusahaan lain (BR-20)
        $data = $request->validate($this->rules($def, $record->id));
        $this->persist($def, $record, $data);

        return back()->with('success', 'Data diperbarui.');
    }

    public function destroy(string $entity, int $id): RedirectResponse
    {
        $def = MasterEntities::find($entity);
        $this->authorizeAction($def, 'delete');

        $record = $def['model']::query()->findOrFail($id);

        if ($record->isInUse()) {
            throw ValidationException::withMessages(['delete' => 'Data masih dipakai dan tidak dapat dihapus.']);
        }

        $record->delete(); // soft delete + audit (BR-16)

        return back()->with('success', 'Data dihapus.');
    }

    private function authorizeAction(array $def, string $action): void
    {
        Gate::authorize("master.{$def['form']}.{$action}");
    }

    private function toRow(array $def, Model $m): array
    {
        $row = ['id' => $m->id];

        foreach ($def['fields'] as $f) {
            $row[$f['key']] = $m->getAttribute($f['key']);
        }

        return $row;
    }

    private function rules(array $def, ?int $ignoreId): array
    {
        $rules = [];

        foreach ($def['fields'] as $f) {
            if ($f['type'] === 'boolean') {
                $rules[$f['key']] = ['boolean'];
                continue;
            }

            $r = [($f['required'] ?? false) ? 'required' : 'nullable'];

            switch ($f['type']) {
                case 'text':
                    array_push($r, 'string', 'max:'.($f['max'] ?? 255));
                    break;
                case 'textarea':
                    array_push($r, 'string', 'max:1000');
                    break;
                case 'number':
                    array_push($r, ($f['integer'] ?? false) ? 'integer' : 'numeric', 'min:'.($f['min'] ?? 0), 'max:'.($f['max'] ?? 9999999999999));
                    break;
                case 'select':
                    $r[] = isset($f['options'])
                        ? Rule::in(array_column($f['options'], 'value'))
                        : TenantRule::exists($f['table'], 'id', $f['where'] ?? []);
                    break;
            }

            if ($f['unique'] ?? false) {
                $r[] = TenantRule::unique($def['table'], $f['key'], $ignoreId);
            }

            $rules[$f['key']] = $r;
        }

        return $rules;
    }

    private function persist(array $def, Model $model, array $data): void
    {
        foreach ($def['fields'] as $f) {
            $value = $data[$f['key']] ?? null;
            $model->{$f['key']} = $value !== null ? $value : ($f['default'] ?? null);
        }

        $model->save();
    }
}