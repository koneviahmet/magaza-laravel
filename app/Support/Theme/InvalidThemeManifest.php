<?php

declare(strict_types=1);

namespace App\Support\Theme;

use RuntimeException;

final class InvalidThemeManifest extends RuntimeException
{
    public static function because(string $slug, string $reason): self
    {
        return new self("Tema \"{$slug}\" geçersiz: {$reason}");
    }
}
