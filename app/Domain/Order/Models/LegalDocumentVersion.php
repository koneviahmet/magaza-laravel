<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sözleşme şablonu sürümü. Şablon Blade değildir: yalnızca {{yer.tutucu}} değiştirilir, kod çalışmaz.
 *
 * @property string $type
 * @property string $title
 * @property string $body_template
 * @property int $version
 * @property string|null $content_hash
 * @property Carbon|null $published_at
 */
#[Fillable(['type', 'locale', 'version', 'title', 'body_template', 'published_at', 'summary_of_changes'])]
class LegalDocumentVersion extends Model
{
    /** Yayınlanmış sürümün metni değiştirilemez (düzenleme = yeni sürüm); yayınlanmış sürüm silinemez. */
    protected static function booted(): void
    {
        static::updating(function (self $doc): void {
            if ($doc->getOriginal('published_at') !== null && $doc->isDirty(['title', 'body_template', 'type', 'locale', 'version'])) {
                throw new \LogicException('Yayınlanmış yasal metin değiştirilemez; yeni sürüm oluşturun.');
            }
        });
        static::deleting(function (self $doc): void {
            if ($doc->getOriginal('published_at') !== null) {
                throw new \LogicException('Yayınlanmış yasal metin silinemez.');
            }
        });
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public static function latestPublished(string $type, string $locale): ?self
    {
        return self::query()->where('type', $type)->where('locale', $locale)
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->orderByDesc('version')->first();
    }

    /** @param Builder<LegalDocumentVersion> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }
}
