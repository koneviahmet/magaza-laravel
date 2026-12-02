<?php

declare(strict_types=1);

namespace App\Console\Commands\Theme;

use App\Settings\ThemeSettings;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Temaları listeler (kod, sürüm, üst tema, kaynak, etkin).')]
#[Signature('theme:list')]
class ThemeListCommand extends Command
{
    public function handle(ThemeManager $themes): int
    {
        $active = rescue(fn (): ?string => resolve(ThemeSettings::class)->active, null, false) ?? $themes->active()->slug;

        $this->table(['Kod', 'Ad', 'Sürüm', 'Üst', 'Kaynak', 'Etkin'], array_map(fn (Theme $t): array => [
            $t->slug, $t->name, $t->version, $t->parent ?? '—', $t->installed ? 'kurulu' : 'çekirdek', $t->slug === $active ? '✓' : '',
        ], array_values($themes->repository()->all())));

        return self::SUCCESS;
    }
}
