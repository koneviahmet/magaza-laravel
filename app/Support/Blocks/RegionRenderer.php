<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use App\Settings\ThemeSettings;
use App\Support\Theme\ThemeManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * `@region('shop_sidebar')` → bölgedeki blokları sırayla çizer (Faz 21.5).
 * Görünürlük: tarih aralığı ve kitle (misafir/üye) sunucuda, cihaz (mobil/masaüstü) CSS ile.
 * Önbellek: block.json "cache" saniyesi > 0 ve kitle "herkes" ise; anahtar tema revizyonunu içerir (ayar değişince geçersiz).
 * Bir blok hata verirse yalnızca o blok atlanır (sayfa çökmez), hata raporlanır.
 */
final readonly class RegionRenderer
{
    public function __construct(private ThemeManager $themes, private BlockRegistry $blocks) {}

    public function render(string $region): HtmlString
    {
        $html = '';
        foreach ($this->themes->regionBlocks($region) as $index => $block) {
            $definition = $this->blocks->get($block['type']);
            if (! $definition instanceof BlockDefinition || ! $definition->allowedIn($region)) {
                continue;
            }

            $visibility = BlockSanitizer::visibility($block['visibility']);
            if (! $this->visible($visibility)) {
                continue;
            }

            $settings = BlockSanitizer::clean($definition->fields, $block['settings']);
            $render = fn (): string => view()->file($definition->view, ['settings' => $settings, 'block' => $definition, 'region' => $region, 'index' => $index])->render();

            try {
                $inner = $definition->cache > 0 && $visibility['audience'] === 'all'
                    ? Cache::remember($this->cacheKey($definition, $settings), $definition->cache, $render)
                    : $render();
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            $device = match ($visibility['device']) {
                'mobile' => ' md:hidden',
                'desktop' => ' max-md:hidden',
                default => '',
            };
            $html .= '<div class="block block-'.e($definition->type).$device.'" data-block="'.e($definition->type).'">'.$inner.'</div>';
        }

        return new HtmlString($html);
    }

    /** @param array{device: string, audience: string, starts_at: string|null, ends_at: string|null} $v */
    private function visible(array $v): bool
    {
        $now = now();
        if ($v['starts_at'] !== null && Date::parse($v['starts_at'])->gt($now)) {
            return false;
        }
        if ($v['ends_at'] !== null && Date::parse($v['ends_at'])->lte($now)) {
            return false;
        }

        $customer = auth('customer')->check();

        return match ($v['audience']) {
            'guest' => ! $customer,
            'customer' => $customer,
            default => true,
        };
    }

    /** @param array<string, mixed> $settings */
    private function cacheKey(BlockDefinition $definition, array $settings): string
    {
        $revision = rescue(fn (): int => resolve(ThemeSettings::class)->revision, 0, false);

        return 'block:'.$this->themes->active()->slug.':'.$revision.':'.app()->getLocale().':'.$definition->type.':'.md5((string) json_encode($settings));
    }
}
