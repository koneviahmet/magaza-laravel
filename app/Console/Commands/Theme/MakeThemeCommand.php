<?php

declare(strict_types=1);

namespace App\Console\Commands\Theme;

use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Description('Yeni tema iskeleti oluşturur (themes/{slug}: theme.json, CSS girişi, theme.php, örnek blok).')]
#[Signature('make:theme {slug : Küçük harf, rakam, tire} {--parent=sade : Üst tema} {--name= : Görünen ad}')]
class MakeThemeCommand extends Command
{
    public function handle(ThemeManager $themes): int
    {
        $slug = (string) $this->argument('slug');
        $parent = (string) $this->option('parent');

        if (! preg_match('/^[a-z][a-z0-9-]{1,31}$/', $slug) || $themes->repository()->find($slug) instanceof Theme) {
            $this->components->error('Geçersiz ya da kullanılan tema kodu.');

            return self::FAILURE;
        }
        if (! $themes->repository()->find($parent) instanceof Theme) {
            $this->components->error("Üst tema yok: {$parent}");

            return self::FAILURE;
        }

        $dir = base_path("themes/{$slug}");
        $name = (string) ($this->option('name') ?: ucfirst($slug));
        File::ensureDirectoryExists("{$dir}/views");
        File::ensureDirectoryExists("{$dir}/assets/css");
        File::ensureDirectoryExists("{$dir}/lang");
        File::ensureDirectoryExists("{$dir}/blocks/duyuru");

        File::put("{$dir}/theme.json", json_encode([
            'name' => $name, 'slug' => $slug, 'version' => '1.0.0', 'parent' => $parent,
            'description' => "{$name} teması.", 'author' => '',
            'requires' => ['core' => '^'.preg_replace('/-.*$/', '', (string) config('store.core_version'))],
            'assets' => ['css' => 'assets/css/theme.css'],
            'settings' => ['colors' => ['fields' => ['primary' => ['type' => 'color', 'default' => '#0f766e', 'label' => 'Ana renk', 'token' => '--color-primary']]]],
            'regions' => [], 'menus' => [], 'templates' => ['page' => []],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        File::put("{$dir}/assets/css/theme.css", "@import '@fontsource-variable/inter';\n@import '../../../../resources/css/theme-core.css';\n@source '../../views';\n@source '../../blocks';\n\n@theme {\n    --color-primary: #0f766e;\n}\n");
        File::put("{$dir}/lang/tr.json", "{}\n");
        File::put("{$dir}/theme.php", "<?php\n\ndeclare(strict_types=1);\n\nuse App\\Support\\Theme\\ThemeContext;\n\n// Yalnızca sunum kaydı (K-085): kanca, view composer, kısa kod. docs/THEMES.md, docs/HOOKS.md\nreturn function (ThemeContext \$theme): void {\n    // \$theme->action('product.after_price', 'partials.taksit-ipucu');\n    // \$theme->filter('body.classes', fn (array \$c): array => [...\$c, '{$slug}']);\n};\n");
        File::put("{$dir}/blocks/duyuru/block.json", json_encode(['name' => 'Duyuru şeridi', 'regions' => ['*'], 'settings' => ['text' => ['type' => 'text', 'label' => 'Metin', 'max' => 140]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
        File::put("{$dir}/blocks/duyuru/view.blade.php", "@if (\$settings['text'])<p class=\"bg-accent-soft px-4 py-2 text-center text-sm\">{{ \$settings['text'] }}</p>@endif\n");

        $this->components->info("Tema oluşturuldu: themes/{$slug}");
        $this->line('  Derleme: npm run build  ·  Denetim: php artisan theme:validate '.$slug);

        return self::SUCCESS;
    }
}
