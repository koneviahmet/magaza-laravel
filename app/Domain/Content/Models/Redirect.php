<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property int $id @property string $source_path @property string|null $target @property int $status_code @property bool $is_active @property bool $is_automatic */
#[Fillable(['source_path', 'target', 'status_code', 'is_active', 'notes'])]
class Redirect extends Model
{
    protected $attributes = ['status_code' => 301, 'is_active' => true, 'is_automatic' => false, 'hits' => 0, 'target' => null, 'notes' => null, 'last_hit_at' => null];

    protected static function booted(): void
    {
        static::saving(fn (Redirect $r): string => $r->source_path = self::normalize($r->source_path));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_automatic' => 'boolean', 'last_hit_at' => 'datetime'];
    }

    /** "/Kategori/Eski-Ad/?x=1" → "/kategori/eski-ad" (sorgu dizesi ve sondaki / atılır). */
    public static function normalize(string $path): string
    {
        $path = (string) parse_url(trim($path), PHP_URL_PATH);
        $path = '/'.trim(mb_strtolower(rawurldecode($path)), '/');

        return mb_substr($path, 0, 500);
    }
}
