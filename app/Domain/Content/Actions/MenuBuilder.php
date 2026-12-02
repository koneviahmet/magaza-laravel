<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Domain\Content\Models\Menu;
use App\Domain\Content\Models\MenuItem;
use Illuminate\Support\Facades\Cache;

/**
 * Panelden yönetilen menüyü temanın beklediği biçime çevirir: list<{name, url, new_tab, children}>.
 * Önbellekte tutulur; menü/sayfa/yazı kaydedilince sürüm artırılır. Hedefi yayında olmayan bağlantı gösterilmez.
 */
final class MenuBuilder
{
    public const string VERSION_KEY = 'menus:version';

    /** @return list<array{name: string, url: string, new_tab: bool, children: list<array<string, mixed>>}>|null null = menü tanımlı değil */
    public static function for(string $location): ?array
    {
        $version = (string) Cache::get(self::VERSION_KEY, '1');

        return Cache::remember("menu:{$location}:".app()->getLocale().":{$version}", now()->addDay(), function () use ($location): ?array {
            $menu = Menu::query()->where('location', $location)->first();
            if (! $menu instanceof Menu) {
                return null;
            }

            $items = MenuItem::query()->where('menu_id', $menu->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

            $byParent = [];
            foreach ($items as $item) {
                $byParent[(int) $item->parent_id][] = $item;
            }

            return self::branch($byParent, 0, 0);
        });
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (string) now()->getTimestampMs());
    }

    /**
     * @param  array<int, list<MenuItem>>  $byParent
     * @return list<array{name: string, url: string, new_tab: bool, children: list<array<string, mixed>>}>
     */
    private static function branch(array $byParent, int $parentId, int $depth): array
    {
        $out = [];
        foreach ($byParent[$parentId] ?? [] as $item) {
            $url = $item->resolveUrl();
            if ($url === null) {
                continue;
            }
            $out[] = [
                'name' => (string) $item->getTranslation('label', app()->getLocale()),
                'url' => $url,
                'new_tab' => $item->open_in_new_tab,
                'children' => $depth < 2 ? self::branch($byParent, $item->id, $depth + 1) : [],
            ];
        }

        return $out;
    }
}
