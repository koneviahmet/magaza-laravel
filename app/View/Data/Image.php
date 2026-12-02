<?php

declare(strict_types=1);

namespace App\View\Data;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Tema için görsel: dönüşüm henüz üretilmediyse orijinale düşer.
 * `cardSrcset` (400/800 kare) ürün kartlarında, `mainSrcset` (800 kare / 1600) ürün sayfasında kullanılır;
 * yalnızca üretilmiş dönüşümler listelenir. `*Avif` kümeleri varsa tema `<picture><source type="image/avif">` ekler (19.12).
 */
final readonly class Image
{
    public function __construct(
        public string $url,
        public string $thumb,
        public string $alt,
        public ?string $cardSrcset = null,
        public ?string $mainSrcset = null,
        public ?string $cardSrcsetAvif = null,
        public ?string $mainSrcsetAvif = null,
    ) {}

    public static function fromMedia(?Media $media, string $alt): ?self
    {
        if (! $media instanceof Media) {
            return null;
        }

        $has = fn (string $c): bool => $media->hasGeneratedConversion($c);
        $pick = fn (string $c): string => $has($c) ? $media->getUrl($c) : $media->getUrl();
        $set = fn (array $widths, int $min = 2): ?string => ($parts = array_values(array_filter(array_map(
            fn (string $c, int $w): ?string => $has($c) ? $media->getUrl($c).' '.$w.'w' : null, array_keys($widths), $widths,
        )))) !== [] && count($parts) >= $min ? implode(', ', $parts) : null;

        return new self(
            url: $pick('large'),
            thumb: $pick('thumb'),
            alt: $alt,
            cardSrcset: $set(['thumb' => 400, 'square' => 800]),
            mainSrcset: $set(['square' => 800, 'large' => 1600]),
            // AVIF: tüm genişlikler üretilmişse (yarım küme tarayıcıyı küçük görsele kilitler).
            cardSrcsetAvif: $set(['thumb-avif' => 400, 'square-avif' => 800], 2),
            mainSrcsetAvif: $set(['square-avif' => 800, 'large-avif' => 1600], 2),
        );
    }
}
