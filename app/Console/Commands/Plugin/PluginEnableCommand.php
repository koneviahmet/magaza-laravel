<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Domain\Plugin\Actions\ActivatePluginAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Eklentiyi etkinleştirir (migration + izinler).')]
#[Signature('plugin:enable {slug}')]
class PluginEnableCommand extends Command
{
    public function handle(ActivatePluginAction $activate): int
    {
        try {
            $plugin = $activate->handle((string) $this->argument('slug'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->components->info("{$plugin->name} etkin.");

        return self::SUCCESS;
    }
}
