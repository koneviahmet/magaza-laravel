<?php

declare(strict_types=1);

namespace App\Console\Commands\Theme;

use App\Support\Theme\ThemePackages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Zip tema paketini doğrulayıp kurar (storage/app/themes). Panel yüklemesiyle aynı denetimler.')]
#[Signature('theme:install {zip : Paket yolu} {--force : Aynı kodlu kurulu temanın üzerine yaz}')]
class ThemeInstallCommand extends Command
{
    public function handle(ThemePackages $packages): int
    {
        try {
            $theme = $packages->install((string) $this->argument('zip'), (bool) $this->option('force'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        activity('theme')->withProperties(['theme' => $theme->slug, 'version' => $theme->version, 'via' => 'cli'])->log('Tema yüklendi');
        $this->components->info("{$theme->name} {$theme->version} kuruldu: {$theme->path}");

        return self::SUCCESS;
    }
}
