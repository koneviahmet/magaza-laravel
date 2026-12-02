<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginValidator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Eklenti manifestini ve mimari kuralları denetler (CI\'da kullanılabilir).')]
#[Signature('plugin:validate {slug? : Boşsa tüm eklentiler}')]
class PluginValidateCommand extends Command
{
    public function handle(PluginManager $plugins, PluginValidator $validator): int
    {
        $plugins->repository()->flush();
        $slug = $this->argument('slug');
        $failed = false;

        foreach ($plugins->repository()->invalid() as $bad => $error) {
            if ($slug === null || $slug === $bad) {
                $this->components->error($error);
                $failed = true;
            }
        }

        $targets = $slug === null ? $plugins->repository()->all() : array_filter([$plugins->repository()->find((string) $slug)]);
        if ($slug !== null && $targets === [] && ! $failed) {
            $this->components->error("Eklenti yok: {$slug}");

            return self::FAILURE;
        }

        foreach ($targets as $manifest) {
            $problems = $validator->validate($manifest);
            $problem = $plugins->problem($manifest, [...$plugins->activeSlugs(), $manifest->slug], requireActive: false);
            if ($problem !== null) {
                $problems[] = $problem;
            }
            if ($problems === []) {
                $this->components->twoColumnDetail($manifest->slug, '<fg=green>temiz</>');
            } else {
                $failed = true;
                $this->components->twoColumnDetail($manifest->slug, '<fg=red>'.count($problems).' sorun</>');
                foreach ($problems as $p) {
                    $this->line("  - {$p}");
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
