<?php

namespace App\Domain\Master\Http\Controllers;

use App\Domain\Master\Actions\DeleteItem;
use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Http\Requests\ItemRequest;
use App\Domain\Master\MasterEntities;
use App\Domain\Inventory\SerialLedger;
use App\Domain\Master\Models\Brand;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\ItemCategory;
use App\Domain\Master\Models\Unit;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('master.item.view');

        $search = trim((string) $request->query('search', ''));
        $type = (string) $request->query('type', '');

        $rows = Item::query()
            ->with(['category:id,name', 'brand:id,name', 'baseUnit:id,name'])
            ->when($search !== '', fn ($q) => $this->matching($q, $search))
            ->when(in_array($type, Item::TYPES, true), fn ($q) => $q->where('type', $type))
            ->orderBy('code')->paginate(15)->withQueryString()
            ->through(fn (Item $i) => [
                'id' => $i->id,
                'code' => $i->code,
                'name' => $i->name,
                'type' => $i->type,
                'category' => $i->category?->name,
                'brand' => $i->brand?->name,
                'base_unit' => $i->baseUnit?->name,
                'price_mode' => $i->price_mode,
                'sell_status' => $i->sell_status,
                'cost_price' => $i->cost_price,
                'has_image' => (bool) $i->image_path,
            ]);

        return Inertia::render('Master/Items/Index', [
            'entities' => MasterEntities::tabs(),
            'rows' => $rows,
            'filters' => ['search' => $search, 'type' => $type],
            'can' => [
                'create' => Gate::allows('master.item.create'),
                'update' => Gate::allows('master.item.update'),
                'delete' => Gate::allows('master.item.delete'),
            ],
        ]);
    }

    /** Pencarian cepat (kode/nama/barcode) untuk komponen rakitan; dipakai ulang form transaksi nanti. */
    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('master.item.view');

        $q = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', '');

        $items = Item::query()->with('units.unit')
            ->when($q !== '', fn ($query) => $this->matching($query, $q))
            ->when(in_array($type, Item::TYPES, true), fn ($query) => $query->where('type', $type))
            ->orderBy('code')->limit(20)->get();

        return response()->json($items->map(fn (Item $i) => [
            'id' => $i->id,
            'code' => $i->code,
            'name' => $i->name,
            'type' => $i->type,
            'has_image' => (bool) $i->image_path,
            'track_serial' => (bool) $i->track_serial,
            'base_unit_id' => $i->base_unit_id,
            'units' => $i->units->map(fn ($u) => [
                'unit_id' => $u->unit_id,
                'name' => $u->unit->name,
                'conversion' => $u->conversion,
                'barcode' => $u->barcode,
            ])->all(),
        ])->all());
    }

    /** Serial yang tersedia di sebuah gudang (untuk memilih serial saat menjual atau meretur beli). */
    public function serials(Request $request, int $id): JsonResponse
    {
        abort_unless(Gate::any(['sales.sale.create', 'sales.sale.update', 'sales.pos.create', 'purchasing.purchase_return.create', 'purchasing.purchase_return.update']), 403);

        $data = $request->validate(['department_id' => ['required', TenantRule::exists('departments')], 'q' => ['nullable', 'string', 'max:100']]);
        Item::query()->findOrFail($id);

        return response()->json(SerialLedger::available($id, (int) $data['department_id'], (string) ($data['q'] ?? '')));
    }

    public function create(): Response
    {
        Gate::authorize('master.item.create');

        return Inertia::render('Master/Items/Form', [
            'item' => null,
            'lookups' => $this->lookups(),
            'entities' => MasterEntities::tabs(),
        ]);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('master.item.update');

        $item = Item::query()
            ->with(['units', 'tiers', 'levelPrices', 'components.componentItem.units.unit'])
            ->findOrFail($id);

        return Inertia::render('Master/Items/Form', [
            'item' => $this->formData($item),
            'lookups' => $this->lookups(),
            'entities' => MasterEntities::tabs(),
        ]);
    }

    public function store(ItemRequest $request, SaveItem $action): RedirectResponse
    {
        $action->handle($request->validated());

        return redirect()->route('master.items.index')->with('success', 'Item disimpan.');
    }

    public function update(ItemRequest $request, int $id, SaveItem $action): RedirectResponse
    {
        $item = Item::query()->findOrFail($id);
        $action->handle($request->validated(), $item);

        return redirect()->route('master.items.index')->with('success', 'Item diperbarui.');
    }

    public function destroy(int $id, DeleteItem $action): RedirectResponse
    {
        Gate::authorize('master.item.delete');

        $action->handle(Item::query()->findOrFail($id));

        return back()->with('success', 'Item dihapus.');
    }

    private function matching($query, string $term)
    {
        return $query->where(function ($w) use ($term) {
            $w->where('code', 'ilike', "%{$term}%")
                ->orWhere('name', 'ilike', "%{$term}%")
                ->orWhereHas('units', fn ($u) => $u->where('barcode', 'ilike', "%{$term}%"));
        });
    }

    private function lookups(): array
    {
        return [
            'categories' => ItemCategory::query()->orderBy('name')->get(['id', 'name']),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'units' => Unit::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function formData(Item $i): array
    {
        return [
            'id' => $i->id,
            'code' => $i->code,
            'name' => $i->name,
            'type' => $i->type,
            'category_id' => (string) ($i->category_id ?? ''),
            'brand_id' => (string) ($i->brand_id ?? ''),
            'base_unit_id' => (string) $i->base_unit_id,
            'cost_price' => $this->num($i->cost_price),
            'sell_status' => $i->sell_status,
            'price_mode' => $i->price_mode,
            'disc1' => $this->num($i->disc1),
            'disc2' => $this->num($i->disc2),
            'disc3' => $this->num($i->disc3),
            'min_stock' => $this->num($i->min_stock),
            'track_serial' => (bool) $i->track_serial,
            'has_image' => (bool) $i->image_path,
            // Baris pertama selalu satuan dasar.
            'units' => $i->units->sortBy(fn ($u) => $u->unit_id === $i->base_unit_id ? 0 : 1)->values()->map(fn ($u) => [
                'unit_id' => (string) $u->unit_id,
                'conversion' => $this->num($u->conversion),
                'barcode' => $u->barcode ?? '',
                'cost_price' => $this->num($u->cost_price),
                'sell_price' => $this->num($u->sell_price),
            ])->all(),
            'tiers' => $i->tiers->map(fn ($t) => [
                'unit_id' => (string) $t->unit_id,
                'up_to_qty' => $this->num($t->up_to_qty),
                'price' => $this->num($t->price),
            ])->all(),
            'level_prices' => $i->levelPrices->map(fn ($l) => [
                'unit_id' => (string) $l->unit_id,
                'level' => (string) $l->level,
                'price' => $this->num($l->price),
            ])->all(),
            'components' => $i->components->map(fn ($c) => [
                'component_item_id' => (string) $c->component_item_id,
                'label' => $c->componentItem->code.' - '.$c->componentItem->name,
                'unit_id' => (string) $c->unit_id,
                'qty' => $this->num($c->qty),
                'units' => $c->componentItem->units->map(fn ($u) => [
                    'unit_id' => $u->unit_id,
                    'name' => $u->unit->name,
                ])->all(),
            ])->all(),
        ];
    }

    private function num(?string $v): string
    {
        if ($v === null) {
            return '';
        }

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }
}