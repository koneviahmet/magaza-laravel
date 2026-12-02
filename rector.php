<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use RectorLaravel\Set\LaravelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/plugins',
        __DIR__.'/tests',
    ])
    ->withPhpSets()
    // Paketlerden yayınlanan dosyalara dokunma (orijinal davranışları korunmalı).
    ->withSkip([
        // Larastan ile çelişiyor (nullsafe + ?? uyarısı) / spatie ayar sınıflarına varsayılan değer ekliyor.
        TernaryToNullsafeCoalesceRector::class,
        RestoreDefaultNullToNullableTypePropertyRector::class,
        __DIR__.'/config/activitylog.php',
        __DIR__.'/config/horizon.php',
        __DIR__.'/config/livewire.php',
        __DIR__.'/config/media-library.php',
        __DIR__.'/config/permission.php',
        __DIR__.'/config/settings.php',
        __DIR__.'/database/migrations/2022_12_14_083707_create_settings_table.php',
        __DIR__.'/database/migrations/2026_11_29_193252_create_activity_log_table.php',
        __DIR__.'/database/migrations/2026_11_29_193252_create_media_table.php',
        __DIR__.'/database/migrations/2026_11_29_193252_create_permission_tables.php',
    ])
    ->withComposerBased(laravel: true)
    ->withSets([
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
    ])
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true, earlyReturn: true);
