<?php

declare(strict_types=1);

namespace App\Support\Blocks;

/**
 * block.json ile tanımlanan blok türü (Faz 21.5). Çekirdek: resources/blocks/{tip}, tema: themes/{tema}/blocks/{tip}.
 *
 * Alan türleri: text, textarea, richtext, url, image, color, select, toggle, number, category, datetime, repeater.
 */
final readonly class BlockDefinition
{
    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  list<string>  $regions  ['*'] = her bölge
     */
    public function __construct(
        public string $type,
        public string $name,
        public string $description,
        public string $icon,
        public array $fields,
        public array $regions,
        public int $cache,
        public bool $superAdminOnly,
        public string $view,
        public string $source,
    ) {}

    /** @param array<string, mixed> $json */
    public static function fromJson(string $type, array $json, string $dir, string $source): self
    {
        return new self(
            type: $type,
            name: (string) ($json['name'] ?? $type),
            description: (string) ($json['description'] ?? ''),
            icon: (string) ($json['icon'] ?? 'heroicon-o-square-2-stack'),
            fields: array_filter((array) ($json['settings'] ?? []), is_array(...)),
            regions: array_values(array_map(strval(...), (array) ($json['regions'] ?? ['*']))),
            cache: max(0, min(86400, (int) ($json['cache'] ?? 0))),
            superAdminOnly: (bool) ($json['super_admin_only'] ?? false),
            view: $dir.'/view.blade.php',
            source: $source,
        );
    }

    public function allowedIn(string $region): bool
    {
        return in_array('*', $this->regions, true) || in_array($region, $this->regions, true);
    }
}
