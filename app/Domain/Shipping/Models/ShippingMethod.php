<?php

declare(strict_types=1);

namespace App\Domain\Shipping\Models;

use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Enums\ShippingCalculatorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property ShippingCalculatorType $calculator
 * @property array<string, mixed> $config
 * @property Money|null $free_over_amount
 * @property Money|null $min_order_amount
 * @property Money|null $max_order_amount
 * @property list<int>|null $allowed_province_ids
 * @property int $vat_rate
 * @property bool $supports_cod
 * @property bool $is_active
 * @property string|null $carrier
 * @property int|null $estimated_days_min
 * @property int|null $estimated_days_max
 */
#[Fillable([
    'name', 'description', 'carrier', 'calculator', 'config', 'free_over_amount', 'vat_rate', 'allowed_province_ids',
    'min_order_amount', 'max_order_amount', 'supports_cod', 'estimated_days_min', 'estimated_days_max', 'is_active', 'sort_order',
])]
class ShippingMethod extends Model
{
    use HasLocalizedTranslations;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $attributes = ['vat_rate' => 20, 'supports_cod' => true, 'is_active' => true, 'sort_order' => 0, 'config' => '{}'];

    protected function casts(): array
    {
        return [
            'calculator' => ShippingCalculatorType::class,
            'config' => 'array',
            'allowed_province_ids' => 'array',
            'free_over_amount' => MoneyCast::class,
            'min_order_amount' => MoneyCast::class,
            'max_order_amount' => MoneyCast::class,
            'supports_cod' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function estimateLabel(): ?string
    {
        return match (true) {
            $this->estimated_days_min !== null && $this->estimated_days_max !== null => __s(':min–:max iş günü', ['min' => $this->estimated_days_min, 'max' => $this->estimated_days_max]),
            $this->estimated_days_max !== null => __s(':max iş günü içinde', ['max' => $this->estimated_days_max]),
            default => null,
        };
    }
}
