<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use RuntimeException;

final class InvalidPluginManifest extends RuntimeException
{
    public static function because(string $slug, string $reason): self
    {
        return new self("Eklenti \"{$slug}\": {$reason}");
    }
}
