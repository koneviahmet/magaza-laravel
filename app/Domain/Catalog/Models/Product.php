<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\ProductRelationType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\CommerceSettings;
use App\Support\Media\ImageFormats;
use Database\Factories\Catalog\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property int $id
 * @property string $slug
 * @property ProductStatus $status
 * @property Carbon|null $published_at
 * @property bool $has_variants
 * @property int $vat_rate
 * @property Money|null $min_price
 * @property Money|null $max_price
 * @property bool $in_stock
 * @property int|null $primary_category_id
 */
#[Fillable([
    'status', 'published_at', 'name', 'slug', 'short_description', 'description', 'meta_title', 'meta_description',
    'brand_id', 'primary_category_id', 'has_variants', 'vat_rate', 'is_featured', 'video_url', 'position',
])]
class Product extends Model implements HasMedia
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasLocalizedTranslations, InteractsWithMedia, LogsActivity, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'short_description', 'description', 'meta_title', 'meta_description'];

    protected $attributes = [
        'status' => 'draft', 'has_variants' => false, 'is_featured' => false, 'in_stock' => false,
        'reviews_count' => 0, 'position' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'published_at' => 'datetime',
            'has_variants' => 'boolean',
            'is_featured' => 'boolean',
            'in_stock' => 'boolean',
            'min_price' => MoneyCast::class,
            'max_price' => MoneyCast::class,
        ];
    }

    /** Yayında: durum "yayında" ve yayın tarihi gelmiş. */
    /** @param Builder<Product> $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', ProductStatus::Published)
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /** Mağazada görünür: yayında + (ayara göre) stokta. */
    /** @param Builder<Product> $query */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $this->published($query);
        $query->unless(resolve(CommerceSettings::class)->show_out_of_stock, fn (Builder $q) => $q->where('in_stock', true));
    }

    public function isPublished(): bool
    {
        return $this->status === ProductStatus::Published && ($this->published_at === null || $this->published_at->isPast());
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function primaryCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'primary_category_id');
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withPivot('position');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    /** @return HasOne<ProductVariant, $this> */
    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /** @return BelongsToMany<Attribute, $this> Varyant eksenleri */
    public function optionAttributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'product_option_attributes')->withPivot('position')->orderByPivot('position');
    }

    /** @return HasMany<ProductAttributeValue, $this> */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    /** @return BelongsToMany<Badge, $this> */
    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class)->withPivot(['starts_at', 'ends_at']);
    }

    /** @return BelongsToMany<Product, $this> */
    public function relatedProducts(ProductRelationType $type = ProductRelationType::Related): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_relations', 'product_id', 'related_product_id')
            ->wherePivot('type', $type->value)->withPivot(['type', 'position'])->orderByPivot('position');
    }

    /** @return HasManyThrough<StockMovement, ProductVariant, $this> */
    public function stockMovements(): HasManyThrough
    {
        return $this->hasManyThrough(StockMovement::class, ProductVariant::class)->withTrashedParents();
    }

    /** @return HasMany<ProductReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('gallery')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->queued()->fit(Fit::Crop, 400, 400)->format('webp');
        // Yüksek yoğunluklu ekranlar ve ürün sayfası için kare 800 (srcset).
        $this->addMediaConversion('square')->queued()->fit(Fit::Crop, 800, 800)->format('webp');
        $this->addMediaConversion('large')->queued()->fit(Fit::Max, 1600, 1600)->format('webp');

        // AVIF (≈ %20–30 daha küçük): destekleyen sunucuda aynı ölçülerde; <picture> ile WebP'ye düşer (19.12).
        if (ImageFormats::avifEnabled()) {
            $this->addMediaConversion('thumb-avif')->queued()->fit(Fit::Crop, 400, 400)->format('avif');
            $this->addMediaConversion('square-avif')->queued()->fit(Fit::Crop, 800, 800)->format('avif');
            $this->addMediaConversion('large-avif')->queued()->fit(Fit::Max, 1600, 1600)->format('avif');
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('catalog')
            ->logOnly(['name', 'slug', 'status', 'published_at', 'brand_id', 'primary_category_id', 'vat_rate', 'is_featured'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
