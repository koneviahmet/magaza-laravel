<?php

declare(strict_types=1);

namespace App\View\Data;

use App\Settings\SeoSettings;

/** Sayfa başına SEO bilgisi; temalar layout'ta basar. */
final class Seo
{
    /** @param array<string, mixed>|null $jsonLd */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $canonical = null,
        public ?string $image = null,
        public string $type = 'website',
        public ?array $jsonLd = null,
        public bool $noindex = false,
    ) {}

    public static function make(?string $pageTitle = null, ?string $description = null): self
    {
        $settings = resolve(SeoSettings::class);
        $store = store()->name();
        $title = $pageTitle === null ? $store : str_replace('%s', $pageTitle, $settings->title_template);

        return new self(
            title: $title,
            description: $description ?? $settings->default_meta_description,
            canonical: url()->current(),
            image: $settings->default_og_image ? asset('storage/'.$settings->default_og_image) : null,
        );
    }

    public function robots(): string
    {
        return $this->noindex || ! resolve(SeoSettings::class)->allow_indexing ? 'noindex, nofollow' : 'index, follow';
    }
}
