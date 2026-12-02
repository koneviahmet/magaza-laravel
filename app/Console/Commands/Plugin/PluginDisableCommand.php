<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Domain\Plugin\Actions\DeactivatePluginAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Eklentiyi devre dışı bırakır (veri korunur). Panel açılmıyorsa kurtarma için de kullanılır.')]
#[Signature('plugin:disable {slug}')]
class PluginDisableCommand extends Command
{
    public function handle(DeactivatePluginAction $deactivate): int
    {
        try {
            $deactivate->handle((string) $this->argument('slug'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->components->info('Devre dışı.');

        return self::SUCCESS;
    }
}
