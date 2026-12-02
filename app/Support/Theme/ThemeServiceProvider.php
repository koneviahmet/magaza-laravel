<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Queries\ProductQuery;
use App\Support\Blocks\BlockRegistry;
use App\Support\Blocks\BlockSanitizer;
use App\Support\Hooks\Hooks;
use Illuminate\Contracts\View\Factory;
use Illuminate\Foundation\Vite;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\ComponentAttributeBag;

/**
 * Tema görünümlerini (theme::), bileşenleri (<x-theme::...>), çevirileri ve Blade direktiflerini kaydeder.
 * Bileşenler görünüm adıyla (theme::components.*) çözülür; böylece tema değişince yol listesi
 * yeniden yazılır ve eski temanın bileşenleri araya girmez.
 */
class ThemeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ThemeRepository::class, fn (): ThemeRepository => new ThemeRepository(base_path('themes'), (string) config('store.themes_path', storage_path('app/themes'))));
        $this->app->singleton(ThemeManager::class);
        $this->app->singleton(Hooks::class);
        $this->app->singleton(Shortcodes::class);
        $this->app->scoped(BlockRegistry::class);
    }

    public function boot(): void
    {
        Blade::anonymousComponentNamespace('theme::components', 'theme');

        Blade::directive('themeTokens', fn (): string => '<?php echo \'<style nonce="\'.e(\Illuminate\Support\Facades\Vite::cspNonce() ?? \'\').\'">\'.app(\App\Support\Theme\ThemeManager::class)->tokensCss().\'</style>\'; ?>');
        Blade::directive('themeAssets', fn (): string => '<?php echo \App\Support\Theme\ThemeServiceProvider::assetsHtml(); ?>');

        // Kancalar (Faz 21.1): @hook('product.after_price', $product) → eylem çıktıları; hook_filter() → süzgeç.
        Blade::directive('hook', fn (string $expression): string => "<?php echo app(\\App\\Support\\Hooks\\Hooks::class)->doAction({$expression}); ?>");

        // Blok bölgeleri (Faz 21.5): @region('home')
        Blade::directive('region', fn (string $expression): string => "<?php echo app(\\App\\Support\\Blocks\\RegionRenderer::class)->render({$expression}); ?>");

        // Çekirdek kısa kodlar (Faz 21.10): [urunler kategori="slug" adet="4"], [buton url="/…"]Yazı[/buton]
        $this->app->booted(function (): void {
            $codes = resolve(Shortcodes::class);
            $codes->register('urunler', function (array $a): \Illuminate\Contracts\View\View {
                $category = isset($a['kategori']) ? Category::query()->where('slug', $a['kategori'])->value('id') : null;
                $cards = ProductQuery::block($category !== null ? 'category' : (string) ($a['kaynak'] ?? 'featured'), $category, (int) ($a['adet'] ?? 4));

                return view('theme::components.product-grid', ['products' => $cards, 'attributes' => new ComponentAttributeBag(['class' => 'not-prose my-6'])]);
            });
            $codes->register('buton', function (array $a, string $inner): HtmlString {
                $url = BlockSanitizer::url((string) ($a['url'] ?? ''));

                return new HtmlString($url === null ? e(strip_tags($inner)) : '<a href="'.e($url).'" class="btn btn-primary not-prose">'.e(strip_tags($inner)).'</a>');
            });
        });

        // Canlı önizleme çubuğu — çekirdek kancası, her temada (Faz 21.8).
        $this->app->booted(fn () => resolve(Hooks::class)->addAction('body.open', fn (): Factory|\Illuminate\Contracts\View\View|null => resolve(ThemeManager::class)->previewing() ? view('theme.preview-bar') : null, 0, 'core'));

        Paginator::defaultView('theme::partials.pagination');
        Paginator::defaultSimpleView('theme::partials.pagination');

        $this->app->booted(fn () => self::apply());
    }

    /** Aktif temaya göre görünüm ve çeviri yollarını (yeniden) kaydeder. Her mağaza isteğinde çağrılır. */
    public static function apply(): void
    {
        $themes = resolve(ThemeManager::class);
        $themes->refresh();

        View::replaceNamespace('theme', $themes->viewPaths());
        View::getFinder()->flush();

        foreach ($themes->langPaths() as $path) {
            resolve('translator')->addJsonPath($path);
        }

        // Temaların theme.php kayıtları (kanca, composer, kısa kod) — Faz 21.2, K-085.
        ThemeContext::boot($themes, resolve(Hooks::class));
    }

    /** Etkin temanın stilleri: çekirdek temada Vite girişi, kurulu temada önceden derlenmiş CSS (içerik özetli adres). */
    public static function assetsHtml(): string
    {
        $theme = resolve(ThemeManager::class)->active();
        if (($entry = $theme->cssEntry()) !== null) {
            return (string) resolve(Vite::class)([$entry]);
        }

        $chain = array_reverse(resolve(ThemeManager::class)->chain());
        $html = '';
        foreach ($chain as $t) {
            if (($entry = $t->cssEntry()) !== null) {
                $html .= (string) resolve(Vite::class)([$entry]); // çekirdek üst temanın derlemesi
            } elseif (($dist = $t->distCss()) !== null) {
                $v = substr((string) md5_file($t->path.'/'.$dist), 0, 12);
                $html .= '<link rel="stylesheet" href="'.e(route('theme.asset', ['theme' => $t->slug, 'path' => $dist, 'v' => $v])).'">';
            }
        }

        return $html;
    }
}
