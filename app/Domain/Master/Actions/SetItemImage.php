<?php

namespace App\Domain\Master\Actions;

use App\Domain\Master\Models\Item;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Gambar item disimpan di disk privat per perusahaan dan hanya disajikan lewat rute yang terautentikasi dan ter-scope tenant. */
final class SetItemImage
{
    public function handle(Item $item, ?UploadedFile $file): void
    {
        $old = $item->image_path;

        if ($file) {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? 'jpg';
            $path = $file->storeAs('item-images/'.CurrentCompany::id(), bin2hex(random_bytes(16)).'.'.$ext, 'local');
            $item->forceFill(['image_path' => $path])->save();
        } else {
            $item->forceFill(['image_path' => null])->save();
        }

        if ($old && $old !== $item->image_path) {
            Storage::disk('local')->delete($old);
        }
    }
}
