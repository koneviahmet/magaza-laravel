<?php

declare(strict_types=1);

namespace App\Support\Media;

use Imagick;
use Throwable;

/**
 * Sunucunun ürettiği görsel biçimleri (19.12). AVIF yalnızca görüntü kütüphanesi destekliyorsa üretilir;
 * `MEDIA_AVIF=false` ile kapatılır, `true` ile destek yoksa da istenir (doctor uyarır).
 */
final class ImageFormats
{
    private static ?bool $avifSupported = null;

    public static function avifEnabled(): bool
    {
        $setting = config('media-library.avif', 'auto');

        if (in_array($setting, [false, 'false', '0'], true)) {
            return false;
        }

        return self::avifSupported();
    }

    public static function avifSupported(): bool
    {
        return self::$avifSupported ??= match (config('media-library.image_driver')) {
            'imagick' => class_exists(Imagick::class) && rescue(fn (): bool => Imagick::queryFormats('AVIF') !== [], false, false),
            default => function_exists('imageavif') && (bool) (gd_info()['AVIF Support'] ?? false),
        };
    }

    /** Testler için önbelleği sıfırlar. */
    public static function flush(): void
    {
        self::$avifSupported = null;
    }

    public static function describe(): string
    {
        try {
            return self::avifEnabled() ? 'AVIF + WebP' : (self::avifSupported() ? 'WebP (AVIF kapalı)' : 'WebP (sunucuda AVIF desteği yok)');
        } catch (Throwable) {
            return 'WebP';
        }
    }
}
