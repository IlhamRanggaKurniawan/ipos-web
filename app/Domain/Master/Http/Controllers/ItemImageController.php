<?php

namespace App\Domain\Master\Http\Controllers;

use App\Domain\Master\Actions\SetItemImage;
use App\Domain\Master\Models\Item;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ItemImageController extends Controller
{
    public function show(int $id): StreamedResponse
    {
        abort_unless(Gate::any(['master.item.view', 'sales.sale.create', 'sales.pos.create', 'purchasing.purchase.create']), 403);

        $item = Item::query()->findOrFail($id); // scope tenant (BR-20)
        abort_unless($item->image_path && Storage::disk('local')->exists($item->image_path), 404);

        return Storage::disk('local')->response($item->image_path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, int $id, SetItemImage $action): RedirectResponse
    {
        Gate::authorize('master.item.update');

        $request->validate(['image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048']], [
            'image.mimetypes' => 'Gambar harus berformat JPG, PNG, atau WebP.', 'image.max' => 'Gambar maksimal 2 MB.',
        ]);

        $action->handle(Item::query()->findOrFail($id), $request->file('image'));

        return back()->with('success', 'Gambar item disimpan.');
    }

    public function destroy(int $id, SetItemImage $action): RedirectResponse
    {
        Gate::authorize('master.item.update');

        $action->handle(Item::query()->findOrFail($id), null);

        return back()->with('success', 'Gambar item dihapus.');
    }
}
