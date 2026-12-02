<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ürün özelliği tanımı (Malzeme, Boncuk sayısı...). Seçim tipliler varyant ekseni olabilir.
 *
 * @property int $id
 * @property string $code
 * @property AttributeType $type
 * @property bool $is_variant_option
 * @property string|null $unit
 */
#[Fillable(['code', 'name', 'type', 'unit', 'is_filterable', 'is_variant_option', 'is_visible_on_product', 'position'])]
class Attribute extends Model
{
    use HasLocalizedTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['is_filterable' => false, 'is_variant_option' => false, 'is_visible_on_product' => true, 'position' => 0];

    protected function casts(): array
    {
        return [
            'type' => AttributeType::class,
            'is_filterable' => 'boolean',
            'is_variant_option' => 'boolean',
            'is_visible_on_product' => 'boolean',
        ];
    }

    /** @return HasMany<AttributeValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class)->orderBy('position');
    }
}
