<?php

declare(strict_types=1);

use App\Domain\Content\Actions\MenuBuilder;
use App\Domain\Shared\ValueObjects\Money;
use App\Support\Hooks\Hooks;
use App\Support\Plugins\PluginManager;
use App\Support\Store\Store;
use App\Support\Theme\Shortcodes;
use App\Support\Theme\ThemeManager;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

if (! function_exists('store')) {
    /** Aktif mağaza: store()->name(), store()->currency() */
    function store(): Store
    {
        return resolve(Store::class);
    }
}

if (! function_exists('money')) {
    /** Mağaza para biriminde tutar: money(12990)->format() → "₺129,90" */
    function money(int $amount): Money
    {
        return store()->money($amount);
    }
}

if (! function_exists('theme_setting')) {
    /** Aktif temanın ayarı: theme_setting('layout.product_grid') */
    function theme_setting(string $key, mixed $default = null): mixed
    {
        return resolve(ThemeManager::class)->setting($key, $default);
    }
}

if (! function_exists('plugin_setting')) {
    /** Eklenti ayarı: plugin_setting('whatsapp-destek.phone'). Secret alanlar çözülmüş döner — görünümde basmayın. */
    function plugin_setting(string $key, mixed $default = null): mixed
    {
        [$plugin, $field] = array_pad(explode('.', $key, 2), 2, '');

        return resolve(PluginManager::class)->setting($plugin, $field, $default);
    }
}

if (! function_exists('__s')) {
    /**
     * Cümle anahtarlı çeviri, her zaman metin. `__()` grup anahtarlarında dizi de döndürebildiği için
     * tipli kodda (Action, DTO) bu kullanılır.
     *
     * @param  array<string, mixed>  $replace
     */
    function __s(string $key, array $replace = []): string
    {
        $value = __($key, $replace);

        return is_string($value) ? $value : $key;
    }
}

if (! function_exists('hook_filter')) {
    /** Süzgeç kancası: hook_filter('seo.title', $title) — docs/HOOKS.md */
    function hook_filter(string $name, mixed $value, mixed ...$args): mixed
    {
        return resolve(Hooks::class)->applyFilters($name, $value, ...$args);
    }
}

if (! function_exists('theme_menu')) {
    /**
     * Menü konumundaki ağaç (Faz 21.4): theme_menu('primary') — konum boşsa null (tema kendi varsayılanını gösterir).
     *
     * @return list<array{name: string, url: string, new_tab: bool, children: list<array<string, mixed>>}>|null
     */
    function theme_menu(string $location): ?array
    {
        return MenuBuilder::for($location);
    }
}

if (! function_exists('block_image')) {
    /** Blok görseli: panelden yüklenen (public disk) yol ya da https adresi. */
    function block_image(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return str_starts_with($path, 'https://') ? $path : Storage::disk('public')->url($path);
    }
}

if (! function_exists('shortcodes')) {
    /** Temizlenmiş içerik HTML'indeki kayıtlı kısa kodları işler (Faz 21.10) — docs/THEMES.md */
    function shortcodes(string $html): HtmlString
    {
        return resolve(Shortcodes::class)->render($html);
    }
}
