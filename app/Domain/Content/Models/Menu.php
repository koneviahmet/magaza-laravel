<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use App\Support\Theme\ThemeManager;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property int $id @property string $location @property string $name */
#[Fillable(['location', 'name'])]
class Menu extends Model
{
    public const array LOCATIONS = ['header' => 'Üst menü', 'footer' => 'Alt bilgi menüsü'];

    /**
     * Çekirdek konumlar + etkin temanın theme.json "menus" konumları (Faz 21.4).
     *
     * @return array<string, string>
     */
    public static function locations(): array
    {
        $theme = array_filter(resolve(ThemeManager::class)->menuLocations(), fn (string $l, string $key): bool => (bool) preg_match('/^[a-z][a-z0-9_-]{1,23}$/', $key), ARRAY_FILTER_USE_BOTH);

        return [...self::LOCATIONS, ...$theme];
    }

    /** @return HasMany<MenuItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
