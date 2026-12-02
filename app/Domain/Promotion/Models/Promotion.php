<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Models;

use App\Domain\Promotion\Engine\Rule;
use App\Domain\Promotion\Enums\ActionType;
use App\Domain\Promotion\Enums\PromotionType;
use App\Domain\Promotion\Queries\PublicCampaigns;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Kampanya veya kupon kuralı. Tutarlar kuruş; `action_config` tipe göre (percent | amount | buy+pay | nth+percent).
 *
 * @property int $id
 * @property string $name
 * @property string $label
 * @property string|null $slug
 * @property bool $is_public
 * @property string|null $description
 * @property PromotionType $type
 * @property ActionType $action_type
 * @property array<string, int> $action_config
 * @property int $priority
 * @property bool $is_exclusive
 * @property list<int>|null $product_ids
 * @property list<int>|null $category_ids
 * @property list<int>|null $brand_ids
 * @property bool $exclude_sale_items
 * @property Money|null $min_subtotal
 * @property int|null $min_quantity
 * @property bool $first_order_only
 * @property Money|null $max_discount_amount
 * @property int|null $usage_limit
 * @property int|null $usage_limit_per_customer
 * @property int $usage_count
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 */
#[Fillable([
    'name', 'label', 'description', 'type', 'action_type', 'action_config', 'priority', 'is_exclusive',
    'product_ids', 'category_ids', 'brand_ids', 'exclude_sale_items', 'min_subtotal', 'min_quantity', 'first_order_only',
    'max_discount_amount', 'usage_limit', 'usage_limit_per_customer', 'starts_at', 'ends_at', 'is_active', 'is_public', 'slug',
])]
class Promotion extends Model
{
    use LogsActivity;
    use SoftDeletes;

    protected $attributes = [
        'priority' => 100, 'is_exclusive' => false, 'exclude_sale_items' => false, 'first_order_only' => false,
        'usage_count' => 0, 'is_active' => true, 'is_public' => false, 'slug' => null, 'description' => null, 'product_ids' => null, 'category_ids' => null,
        'brand_ids' => null, 'min_subtotal' => null, 'min_quantity' => null, 'max_discount_amount' => null,
        'usage_limit' => null, 'usage_limit_per_customer' => null, 'starts_at' => null, 'ends_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'action_type' => ActionType::class,
            'action_config' => 'array',
            'product_ids' => 'array', 'category_ids' => 'array', 'brand_ids' => 'array',
            'is_exclusive' => 'boolean', 'exclude_sale_items' => 'boolean', 'first_order_only' => 'boolean', 'is_active' => 'boolean', 'is_public' => 'boolean',
            'min_subtotal' => MoneyCast::class, 'max_discount_amount' => MoneyCast::class,
            'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => PublicCampaigns::flush());
        static::deleted(fn () => PublicCampaigns::flush());
    }

    /** @return HasMany<Coupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    /** @return HasMany<PromotionRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class);
    }

    /** Aktif, tarih aralığında ve toplam limiti dolmamış. */
    /** @param Builder<Promotion> $query */
    #[Scope]
    protected function running(Builder $query): void
    {
        $now = now();
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->where(fn (Builder $q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'));
    }

    public function isRunning(): bool
    {
        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte(now()))
            && ($this->ends_at === null || $this->ends_at->gt(now()))
            && ($this->usage_limit === null || $this->usage_count < $this->usage_limit);
    }

    public function toRule(?string $couponCode = null): Rule
    {
        return new Rule(
            id: $this->id,
            label: $this->label,
            action: $this->action_type,
            config: array_map(intval(...), $this->action_config),
            priority: $this->priority,
            exclusive: $this->is_exclusive,
            couponCode: $couponCode,
            productIds: array_map(intval(...), $this->product_ids ?? []),
            categoryIds: array_map(intval(...), $this->category_ids ?? []),
            brandIds: array_map(intval(...), $this->brand_ids ?? []),
            excludeSaleItems: $this->exclude_sale_items,
            minSubtotal: $this->min_subtotal?->amount,
            minQuantity: $this->min_quantity,
            firstOrderOnly: $this->first_order_only,
            maxDiscount: $this->max_discount_amount?->amount,
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('promotions')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
