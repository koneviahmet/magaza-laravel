<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Domain\Content\Models\Redirect;

/**
 * Adres değişince eski adresi yeniye 301 ile bağlar. Zincir oluşmaz (eskiyi gösteren yönlendirmeler de yeniye çevrilir),
 * döngü oluşmaz (yeni adres bir yönlendirmenin kaynağıysa o kayıt silinir).
 */
final class RecordSlugRedirectAction
{
    public function handle(string $oldUrl, string $newUrl): void
    {
        $old = Redirect::normalize($oldUrl);
        $new = Redirect::normalize($newUrl);

        if ($old === $new) {
            return;
        }

        Redirect::query()->where('source_path', $new)->delete();
        Redirect::query()->where('target', $old)->update(['target' => $new]);

        $redirect = Redirect::query()->firstOrNew(['source_path' => $old]);
        $redirect->fill(['target' => $new, 'status_code' => 301, 'is_active' => true]);
        $redirect->forceFill(['is_automatic' => true])->save();
    }
}
