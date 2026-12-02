<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Support\Hooks\Hooks;
use Closure;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\View;

/**
 * `theme.php` içine verilen SINIRLI API (K-085). Tema yalnızca sunum kaydı yapar:
 * kanca, view composer ve kısa kod. Uygulama konteynerine, veritabanına, Action'lara erişim verilmez.
 *
 *   return function (ThemeContext $theme): void {
 *       $theme->action('product.after_price', 'partials.taksit-ipucu');
 *       $theme->filter('body.classes', fn (array $c) => [...$c, 'zarif']);
 *       $theme->composer('partials.header', fn ($view) => $view->with('slogan', theme_setting('header.slogan')));
 *   };
 */
final class ThemeContext
{
    /** @var array<string, true> aynı istekte bir composer bir kez kaydedilir */
    private static array $composers = [];

    public function __construct(public readonly Theme $theme, private readonly Hooks $hooks) {}

    /**
     * Eylem: görünüm adı (temanın `theme::` ad alanında; ilk argüman `$arg` olarak gelir) ya da çağrılabilir.
     *
     * @param  string|Closure(mixed...): mixed  $handler
     */
    public function action(string $hook, string|Closure $handler, int $priority = 10): void
    {
        $callback = is_string($handler)
            ? fn (mixed ...$args): \Illuminate\Contracts\View\View => resolve(Factory::class)->first(['theme::'.$handler], ['arg' => $args[0] ?? null, 'args' => $args])
            : $handler;

        $this->hooks->addAction($hook, $callback, $priority, 'theme');
    }

    /** @param Closure(mixed, mixed...): mixed $callback */
    public function filter(string $hook, Closure $callback, int $priority = 10): void
    {
        $this->hooks->addFilter($hook, $callback, $priority, 'theme');
    }

    /** @param Closure(\Illuminate\View\View): void $callback */
    public function composer(string $view, Closure $callback): void
    {
        $key = $this->theme->slug.'|'.$view;
        if (isset(self::$composers[$key])) {
            return;
        }
        self::$composers[$key] = true;

        View::composer('theme::'.$view, function ($v) use ($callback): void {
            // Yalnızca bu tema etkin olduğunda çalışır (tema değişse de composer kalıcıdır).
            if (resolve(ThemeManager::class)->active()->slug === $this->theme->slug || in_array($this->theme, resolve(ThemeManager::class)->chain(), true)) {
                $callback($v);
            }
        });
    }

    /** @param Closure(array<string, string>, string): mixed $render */
    public function shortcode(string $name, Closure $render): void
    {
        resolve(Shortcodes::class)->register($name, $render, 'theme');
    }

    /**
     * Zincirdeki temaların theme.php dosyalarını kökten aktife yükler (alt tema üst temanın kayıtlarına ekler).
     */
    public static function boot(ThemeManager $themes, Hooks $hooks): void
    {
        $hooks->forgetSource('theme');
        resolve(Shortcodes::class)->forgetSource('theme');

        foreach (array_reverse($themes->chain()) as $theme) {
            $file = $theme->path.'/theme.php';
            if (! is_file($file)) {
                continue;
            }

            $register = (static fn (string $__file): mixed => require $__file)($file);
            if ($register instanceof Closure) {
                $register(new self($theme, $hooks));
            }
        }
    }
}
