<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ürün düzeyinde özellik değeri (varyant ekseni olmayanlar). */
#[Fillable(['product_id', 'attribute_id', 'attribute_value_id', 'value_number', 'value_text', 'value_boolean'])]
#[WithoutTimestamps]
class ProductAttributeValue extends Model
{
    use HasLocalizedTranslations;

    /** @var list<string> */
    public array $translatable = ['value_text'];

    protected function casts(): array
    {
        return ['value_number' => 'decimal:3', 'value_boolean' => 'boolean'];
    }

    /** @return BelongsTo<Attribute, $this> */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    /** @return BelongsTo<AttributeValue, $this> */
    public function attributeValue(): BelongsTo
    {
        return $this->belongsTo(AttributeValue::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
