<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Pricing\VariantPrice;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\CatalogSettings;
use Database\Factories\Catalog\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Satılabilir birim. Sepet ve sipariş satırları her zaman varyanta bağlanır.
 *
 * @property int $id
 * @property int $product_id
 * @property string $sku
 * @property Money $price
 * @property Money|null $sale_price
 * @property Carbon|null $sale_starts_at
 * @property Carbon|null $sale_ends_at
 * @property Money|null $cost_price
 * @property bool $track_stock
 * @property int $stock_quantity
 * @property bool $allow_backorder
 * @property Carbon|null $backorder_available_at
 * @property string|null $barcode
 * @property int|null $low_stock_threshold
 * @property bool $is_default
 * @property bool $is_active
 */
#[Fillable([
    'product_id', 'sku', 'barcode', 'option_signature', 'price', 'sale_price', 'sale_starts_at', 'sale_ends_at',
    'cost_price', 'track_stock', 'allow_backorder', 'backorder_available_at', 'low_stock_threshold', 'weight_grams',
    'media_id', 'is_default', 'is_active', 'position',
])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $attributes = [
        'option_signature' => 'default', 'track_stock' => true, 'stock_quantity' => 0, 'allow_backorder' => false,
        'is_default' => false, 'is_active' => true, 'position' => 0,
    ];

    protected function casts(): array
    {
        return [
            'price' => MoneyCast::class,
            'sale_price' => MoneyCast::class,
            'cost_price' => MoneyCast::class,
            'sale_starts_at' => 'datetime',
            'sale_ends_at' => 'datetime',
            'backorder_available_at' => 'date',
            'track_stock' => 'boolean',
            'allow_backorder' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'stock_quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsToMany<AttributeValue, $this> */
    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(AttributeValue::class, 'product_variant_attribute_value')->withPivot('attribute_id');
    }

    /** @return HasMany<StockMovement, $this> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function pricing(): VariantPrice
    {
        return new VariantPrice($this);
    }

    public function isInStock(): bool
    {
        return $this->is_active && (! $this->track_stock || $this->stock_quantity > 0 || $this->allow_backorder);
    }

    public function lowStockThreshold(): int
    {
        return $this->low_stock_threshold ?? resolve(CatalogSettings::class)->low_stock_threshold;
    }

    /** Varyant eksen değerlerinden okunabilir ad: "8 mm / Siyah" */
    public function optionLabel(): string
    {
        return $this->optionValues->map(fn (AttributeValue $v): string => (string) $v->getTranslation('value', app()->getLocale()))->implode(' / ') ?: 'Standart';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('catalog')
            ->logOnly(['sku', 'price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'is_active'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected static function newFactory(): ProductVariantFactory
    {
        return ProductVariantFactory::new();
    }
}
