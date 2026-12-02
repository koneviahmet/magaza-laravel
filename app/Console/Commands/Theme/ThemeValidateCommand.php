<?php

declare(strict_types=1);

namespace App\Console\Commands\Theme;

use App\Support\Theme\ThemeCodeScanner;
use App\Support\Theme\ThemeManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Description('Tema manifestini ve kodunu denetler (K-085: yalnızca sunum).')]
#[Signature('theme:validate {slug? : Boşsa tüm temalar}')]
class ThemeValidateCommand extends Command
{
    public function handle(ThemeManager $themes): int
    {
        try {
            $all = $themes->repository()->all();
        } catch (Throwable $e) {
            $this->components->error('Manifest hatası: '.$e->getMessage());

            return self::FAILURE;
        }

        $slugs = $this->argument('slug') !== null ? [(string) $this->argument('slug')] : array_keys($all);
        $failed = false;

        foreach ($slugs as $slug) {
            $theme = $all[$slug] ?? null;
            if ($theme === null) {
                $this->components->error("Tema yok: {$slug}");
                $failed = true;

                continue;
            }

            $violations = (new ThemeCodeScanner)->scanDirectory($theme->path);
            if ($violations === []) {
                $this->components->twoColumnDetail($slug, '<fg=green>temiz</>');

                continue;
            }

            $failed = true;
            $this->components->twoColumnDetail($slug, '<fg=red>'.count($violations).' ihlal</>');
            foreach ($violations as $v) {
                $this->line("    {$v['file']}:{$v['line']}  {$v['rule']}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
