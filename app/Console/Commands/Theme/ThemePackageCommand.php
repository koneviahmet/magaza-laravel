<?php

declare(strict_types=1);

namespace App\Console\Commands\Theme;

use App\Support\Theme\ThemePackages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Temayı zip paketine çevirir (dağıtım ya da yedek için).')]
#[Signature('theme:package {slug : Paketlenecek tema} {--output= : Zip yolu}')]
class ThemePackageCommand extends Command
{
    public function handle(ThemePackages $packages): int
    {
        try {
            $path = $packages->package((string) $this->argument('slug'), $this->option('output') ?: null);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Paket: {$path}");
        $this->line('  Not: kurulu (zip) temalar Vite ile derlenmez; theme.json "assets.dist" ile derlenmiş CSS içermelidir.');

        return self::SUCCESS;
    }
}
