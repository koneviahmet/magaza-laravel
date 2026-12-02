<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Eklenti durumu (Faz 22): etkin liste, ayar değerleri, otomatik devre dışı bırakılanlar (güvenli mod). */
class PluginSettings extends Settings
{
    /** @phpstan-var list<string> Etkin eklentiler (yükleme sırası bağımlılıklarla belirlenir) */
    public array $active = [];

    /** @phpstan-var array<string, array<string, mixed>> eklenti → alan → değer (secret alanlar şifreli) */
    public array $values = [];

    /** @phpstan-var array<string, array{message: string, at: string}> Hata verip kapatılan eklentiler */
    public array $failed = [];

    public static function group(): string
    {
        return 'plugins';
    }
}
