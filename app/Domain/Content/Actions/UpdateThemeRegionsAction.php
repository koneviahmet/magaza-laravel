<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Models\User;
use App\Settings\ThemeSettings;
use App\Support\Auth\Roles;
use App\Support\Blocks\BlockDefinition;
use App\Support\Blocks\BlockRegistry;
use App\Support\Blocks\BlockSanitizer;
use App\Support\Theme\ThemeManager;
use InvalidArgumentException;

/**
 * Bir temanın bir bölgesindeki blok düzenini kaydeder (Faz 21.5). Tek yazma yolu:
 * bilinmeyen/bölgeye izinsiz blok atılır, "yalnızca Süper Admin" blokları yetkisiz kullanıcıdan gelirse atılır,
 * ayarlar ve görünürlük beyaz listeden geçer. "home" bölgesi v1 ana sayfa düzeniyle eşitlenir.
 */
final readonly class UpdateThemeRegionsAction
{
    public const int MAX_BLOCKS = 30;

    public function __construct(private ThemeManager $themes) {}

    /** @param list<array<string, mixed>> $blocks güvenilmeyen girdi: [['type' => 'banner', 'settings' => [...], 'visibility' => [...]], ...] */
    public function handle(string $theme, string $region, array $blocks, ?User $user = null): void
    {
        $previous = $this->themes->override();
        $this->themes->activate($theme); // kayıt, düzenlenen temanın blok tanımlarıyla yapılır
        try {
            if (! array_key_exists($region, $this->themes->regions())) {
                throw new InvalidArgumentException("Bölge bulunamadı: {$region}");
            }

            $registry = resolve(BlockRegistry::class);
            $registry->flush();
            $superAdmin = $user?->hasRole(Roles::SuperAdmin->value) ?? false;

            $clean = [];
            foreach (array_slice($blocks, 0, self::MAX_BLOCKS) as $block) {
                $definition = $registry->get((string) ($block['type'] ?? ''));
                if (! $definition instanceof BlockDefinition || ! $definition->allowedIn($region) || ($definition->superAdminOnly && ! $superAdmin)) {
                    continue;
                }
                $clean[] = [
                    'type' => $definition->type,
                    'settings' => BlockSanitizer::clean($definition->fields, (array) ($block['settings'] ?? [])),
                    'visibility' => BlockSanitizer::visibility((array) ($block['visibility'] ?? [])),
                ];
            }
        } finally {
            $this->themes->activate($previous);
            resolve(BlockRegistry::class)->flush();
        }

        $settings = resolve(ThemeSettings::class);
        $regions = $settings->regions;
        $regions[$theme][$region] = $clean;
        $settings->regions = $regions;
        if ($region === 'home') {
            $settings->layouts = [...$settings->layouts, $theme => array_map(fn (array $b): array => ['type' => $b['type'], 'settings' => $b['settings']], $clean)];
        }
        $settings->revision++;
        $settings->save();

        activity('theme')->causedBy($user)->withProperties(['theme' => $theme, 'region' => $region, 'blocks' => count($clean)])->log('Bölge blokları güncellendi');
    }
}
