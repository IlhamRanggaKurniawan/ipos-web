<?php

namespace App\Domain\Master\Http\Controllers;

use App\Domain\Master\Models\Item;
use App\Http\Controllers\Controller;
use App\Support\Barcode\Code128;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Cetak label barcode (Code 128): satu label per satuan berbarcode; item tanpa barcode memakai kodenya. */
class ItemBarcodeController extends Controller
{
    public function __invoke(Request $request): View
    {
        Gate::authorize('master.item.view');

        $data = $request->validate([
            'ids' => ['required', 'string', 'max:2000'],
            'copies' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $ids = array_filter(array_map('intval', explode(',', $data['ids'])));
        $copies = (int) ($data['copies'] ?? 1);
        $labels = [];

        foreach (Item::query()->with('units.unit')->whereIn('id', $ids)->orderBy('code')->limit(200)->get() as $item) {
            $codes = $item->units->filter(fn ($u) => $u->barcode)->map(fn ($u) => [$u->barcode, $u->unit->name])->values();

            if ($codes->isEmpty()) {
                $codes = collect([[$item->code, null]]);
            }

            foreach ($codes as [$text, $unit]) {
                try {
                    $svg = Code128::svg($text);
                } catch (\InvalidArgumentException) {
                    continue; // karakter di luar ASCII tidak dapat dibarcode
                }

                for ($i = 0; $i < $copies; $i++) {
                    $labels[] = ['name' => $item->name, 'unit' => $unit, 'text' => $text, 'svg' => $svg];
                }
            }
        }

        return view('items.barcodes', ['labels' => $labels]);
    }
}
