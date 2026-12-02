<?php

declare(strict_types=1);

namespace App\Console\Commands\Theme;

use App\Support\Hooks\HookCatalog;
use App\Support\Hooks\Hooks;
use App\Support\Theme\ThemeServiceProvider;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Kanca kataloğu ve etkin temanın/eklentilerin kayıtları (docs/HOOKS.md).')]
#[Signature('theme:hooks')]
class ThemeHooksCommand extends Command
{
    public function handle(Hooks $hooks): int
    {
        ThemeServiceProvider::apply();
        $inventory = $hooks->inventory();

        $this->components->info('Eylemler');
        $this->table(['Kanca', 'Açıklama', 'Kayıtlar'], array_map(fn (string $name, string $desc): array => [$name, $desc, implode(', ', $inventory['actions'][$name] ?? [])], array_keys(HookCatalog::ACTIONS), HookCatalog::ACTIONS));
        $this->components->info('Süzgeçler');
        $this->table(['Kanca', 'Açıklama', 'Kayıtlar'], array_map(fn (string $name, string $desc): array => [$name, $desc, implode(', ', $inventory['filters'][$name] ?? [])], array_keys(HookCatalog::FILTERS), HookCatalog::FILTERS));

        return self::SUCCESS;
    }
}
