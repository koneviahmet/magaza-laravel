<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

/**
 * Türkçe karakterleri doğru çeviren, tabloda benzersiz slug üretici.
 */
final class SlugGenerator
{
    private const array MAP = [
        'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u', '\'' => '', '’' => '',
    ];

    /** Mağaza rotalarıyla çakışmasın diye kullanılamayan slug'lar. */
    private const array RESERVED = ['sepet', 'odeme', 'hesabim', 'giris', 'kayit', 'ara', 'yonetim', 'api', 'kategori', 'marka', 'urun'];

    public static function slugify(string $text): string
    {
        return Str::slug(strtr($text, self::MAP));
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function unique(string $text, string $model, ?int $ignoreId = null, string $column = 'slug'): string
    {
        $base = self::slugify($text) ?: 'urun';

        if (in_array($base, self::RESERVED, true)) {
            $base .= '-1';
        }

        $slug = $base;
        $i = 2;

        while ($model::query()
            ->withoutGlobalScope(SoftDeletingScope::class) // silinmiş kayıtların adresleriyle de çakışmasın
            ->where($column, $slug)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
