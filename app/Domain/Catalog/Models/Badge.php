<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable(['code', 'name', 'color', 'position', 'is_active'])]
/**
 * @property bool $is_active
 * @property string $color
 * @property-read Pivot $pivot  badge_product: starts_at, ends_at
 */
class Badge extends Model
{
    use HasLocalizedTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['is_active' => true, 'position' => 0, 'color' => '#7a4b2a'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withPivot(['starts_at', 'ends_at']);
    }
}
