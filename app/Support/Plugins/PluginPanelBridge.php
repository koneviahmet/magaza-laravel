<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Throwable;

/** Filament ↔ eklentiler (Faz 22.3): panel kurulurken etkin eklentilerin `panel()` yöntemi çağrılır. */
final class PluginPanelBridge implements Plugin
{
    public function getId(): string
    {
        return 'store-plugins';
    }

    public function register(Panel $panel): void
    {
        $manager = resolve(PluginManager::class);
        $manager->loadActive(app());

        foreach ($manager->loaded() as $slug => $plugin) {
            try {
                $plugin->panel($panel);
            } catch (Throwable $e) {
                $manager->fail($slug, $e);
            }
        }
    }

    public function boot(Panel $panel): void {}
}
