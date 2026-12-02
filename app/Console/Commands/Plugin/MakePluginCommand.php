<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginManifest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Description('Yeni eklenti iskeleti oluşturur (plugins/{slug}).')]
#[Signature('make:plugin {slug : Küçük harf, rakam, tire} {--name= : Görünen ad} {--migration : Örnek plg_ tablosu ekle}')]
class MakePluginCommand extends Command
{
    public function handle(PluginManager $plugins): int
    {
        $slug = (string) $this->argument('slug');
        if (! preg_match(PluginManifest::SLUG, $slug) || $plugins->repository()->find($slug) instanceof PluginManifest) {
            $this->components->error('Geçersiz ya da kullanılan eklenti kodu.');

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: Str::headline($slug));
        $studly = Str::studly($slug);
        $dir = $plugins->repository()->root().'/'.$slug;
        $core = '^'.preg_replace('/-.*$/', '', (string) config('store.core_version'));

        File::ensureDirectoryExists("{$dir}/src");
        File::ensureDirectoryExists("{$dir}/resources/views");
        File::ensureDirectoryExists("{$dir}/lang");

        File::put("{$dir}/plugin.json", json_encode([
            'name' => $name, 'slug' => $slug, 'version' => '1.0.0',
            'description' => "{$name} eklentisi.", 'author' => '',
            'requires' => ['core' => $core],
            'settings' => ['message' => ['type' => 'text', 'label' => 'Mesaj', 'max' => 140, 'default' => '']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        File::put("{$dir}/src/Plugin.php", <<<PHP
            <?php

            declare(strict_types=1);

            namespace Plugins\\{$studly};

            use App\\Support\\Plugins\\AbstractPlugin;

            /** {$name} — docs/PLUGINS.md */
            final class Plugin extends AbstractPlugin
            {
                protected function bootPlugin(): void
                {
                    if (filled(\$this->setting('message'))) {
                        \$this->action('footer.before', 'notice'); // resources/views/notice.blade.php
                    }
                }
            }

            PHP);

        File::put("{$dir}/resources/views/notice.blade.php", "<p class=\"py-2 text-center text-sm\">{{ plugin_setting('{$slug}.message') }}</p>\n");
        File::put("{$dir}/lang/tr.json", "{}\n");

        if ($this->option('migration')) {
            $table = 'plg_'.str_replace('-', '_', $slug).'_items';
            File::ensureDirectoryExists("{$dir}/database/migrations");
            File::put("{$dir}/database/migrations/".date('Y_m_d_His')."_create_{$table}_table.php", <<<PHP
                <?php

                declare(strict_types=1);

                use Illuminate\\Database\\Migrations\\Migration;
                use Illuminate\\Database\\Schema\\Blueprint;
                use Illuminate\\Support\\Facades\\Schema;

                return new class extends Migration
                {
                    public function up(): void
                    {
                        Schema::create('{$table}', function (Blueprint \$table): void {
                            \$table->id();
                            \$table->string('name');
                            \$table->timestamps();
                        });
                    }

                    public function down(): void
                    {
                        Schema::dropIfExists('{$table}');
                    }
                };

                PHP);
        }

        $plugins->repository()->flush();
        $this->components->info("Eklenti oluşturuldu: {$dir}");
        $this->line('  Sonra: php artisan plugin:validate '.$slug.' && php artisan plugin:enable '.$slug);

        return self::SUCCESS;
    }
}
