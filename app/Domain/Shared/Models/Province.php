<?php

declare(strict_types=1);

namespace App\Domain\Shared\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id plaka kodu
 * @property string $name
 * @property string $region
 */
#[Fillable(['id', 'name', 'region'])]
#[WithoutIncrementing]
#[WithoutTimestamps]
class Province extends Model
{
    /** @return array<int, string> [plaka => ad], Türkçe alfabetik */
    public static function options(): array
    {
        return cache()->rememberForever('provinces:options:tr', function (): array {
            $names = self::query()->pluck('name', 'id')->all();
            $collator = new \Collator('tr_TR'); // Türkçe alfabe: A, B, C, Ç, ..., I, İ, ...
            uasort($names, fn (string $a, string $b): int => (int) $collator->compare($a, $b));

            return $names;
        });
    }
}
